<?php

namespace App\Services;

use App\Helpers\Logger;
use PDO;
use PDOException;
use Throwable;

final class SpinService
{
    public function __construct(
        private PDO $pdo,
        private SettingService $settings,
        private PhoneNormalizer $phones
    ) {}

    public function checkPhone(string $phone): array
    {
        $normalized = $this->phones->normalize($phone);
        $stmt = $this->pdo->prepare("SELECT 1 FROM participations WHERE phone_normalized = ? AND status IN ('reserved','completed') LIMIT 1");
        $stmt->execute([$normalized]);
        return ['eligible' => !$stmt->fetchColumn(), 'normalized_phone' => $normalized];
    }

    public function spin(string $fullName, string $phoneOriginal, ?string $deviceUuid, ?string $ip, ?string $userAgent): array
    {
        if (!$this->settings->bool('campaign_active', true)) {
            throw new SpinException('CAMPAIGN_INACTIVE', 'La campagne est actuellement inactive.', 403);
        }
        $phone = $this->phones->normalize($phoneOriginal);
        $today = date('Y-m-d');
        $this->pdo->beginTransaction();

        try {
            $deviceId = $this->resolveDevice($deviceUuid);

            $participantStmt = $this->pdo->prepare(
                'INSERT INTO participants (full_name, phone_original, phone_normalized, created_at, updated_at) VALUES (?, ?, ?, NOW(), NOW()) '
                . 'ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id), full_name = VALUES(full_name), phone_original = VALUES(phone_original), updated_at = NOW()'
            );
            $participantStmt->execute([$fullName, $phoneOriginal, $phone]);
            $participantId = (int) $this->pdo->lastInsertId();

            try {
                $reservation = $this->pdo->prepare("INSERT INTO participations (participant_id, phone_normalized, status, device_id, reserved_at, created_at, updated_at) VALUES (?, ?, 'reserved', ?, NOW(), NOW(), NOW())");
                $reservation->execute([$participantId, $phone, $deviceId]);
            } catch (PDOException $e) {
                if ($e->getCode() === '23000') {
                    $this->pdo->rollBack();
                    throw new SpinException('PHONE_ALREADY_PLAYED', 'Ce numéro a déjà participé.', 409);
                }
                throw $e;
            }
            $participationId = (int) $this->pdo->lastInsertId();

            $giftsStmt = $this->pdo->prepare(
                "SELECT g.id, g.name, g.image_path, g.probability_weight, g.is_no_prize, s.id AS stock_id, s.remaining_stock
                 FROM gifts g
                 LEFT JOIN gift_daily_stock s ON s.gift_id = g.id AND s.stock_date = ?
                 WHERE g.active = 1 AND (g.is_no_prize = 1 OR COALESCE(s.remaining_stock, 0) > 0)
                 ORDER BY g.id FOR UPDATE"
            );
            $giftsStmt->execute([$today]);
            $gifts = $giftsStmt->fetchAll();
            if (!$gifts) {
                throw new SpinException('NO_AVAILABLE_GIFTS', 'Aucun résultat n’est disponible pour le moment.', 409);
            }
            $gift = $this->selectWeighted($gifts);
            $winner = !(bool) $gift['is_no_prize'];
            $result = $winner ? 'winner' : 'no_prize';

            $spinStmt = $this->pdo->prepare('INSERT INTO spins (participant_id, participation_id, device_id, gift_id, result, ip_address, user_agent, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())');
            $agent = (string) $userAgent;
            $agent = function_exists('mb_substr') ? mb_substr($agent, 0, 500) : substr($agent, 0, 500);
            $spinStmt->execute([$participantId, $participationId, $deviceId, $gift['id'], $result, $ip, $agent]);
            $spinId = (int) $this->pdo->lastInsertId();

            $winnerData = null;
            if ($winner) {
                $stock = $this->pdo->prepare('UPDATE gift_daily_stock SET remaining_stock = remaining_stock - 1, updated_at = NOW() WHERE id = ? AND remaining_stock > 0');
                $stock->execute([$gift['stock_id']]);
                if ($stock->rowCount() !== 1) {
                    throw new SpinException('NO_AVAILABLE_GIFTS', 'Le cadeau sélectionné n’est plus disponible.', 409);
                }
                $reference = $this->createWinner($spinId, $participantId, (int) $gift['id']);
                $winnerData = ['reference_code' => $reference];
            }

            $complete = $this->pdo->prepare("UPDATE participations SET status = 'completed', completed_at = NOW(), updated_at = NOW() WHERE id = ? AND status = 'reserved'");
            $complete->execute([$participationId]);
            if ($complete->rowCount() !== 1) {
                throw new SpinException('SERVER_ERROR', 'Impossible de finaliser la participation.', 500);
            }
            $this->pdo->commit();

            return [
                'spin_id' => $spinId,
                'result' => $result,
                'gift' => [
                    'id' => (int) $gift['id'],
                    'name' => $gift['name'],
                    'image_url' => public_asset_url($gift['image_path']),
                ],
                'winner' => $winnerData,
            ];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            if (!$e instanceof SpinException) {
                Logger::error('Spin transaction failed', $e, ['phone_hash' => hash('sha256', $phone)]);
            }
            throw $e;
        }
    }

    private function resolveDevice(?string $uuid): ?int
    {
        $uuid = trim((string) $uuid);
        $enforced = $this->settings->bool('device_validation_enabled', false);
        if ($uuid === '') {
            if ($enforced) {
                throw new SpinException('INVALID_DEVICE', 'Appareil non autorisé.', 403);
            }
            return null;
        }
        if (!preg_match('/^[A-Za-z0-9._:-]{8,191}$/', $uuid)) {
            throw new SpinException('INVALID_DEVICE', 'Identifiant d’appareil invalide.', 403);
        }
        $find = $this->pdo->prepare('SELECT id, active FROM devices WHERE device_uuid = ? FOR UPDATE');
        $find->execute([$uuid]);
        $device = $find->fetch();
        if (!$device) {
            if ($enforced) {
                throw new SpinException('INVALID_DEVICE', 'Appareil non autorisé.', 403);
            }
            $insert = $this->pdo->prepare('INSERT INTO devices (device_uuid, active, last_seen_at, created_at, updated_at) VALUES (?, 1, NOW(), NOW(), NOW())');
            $insert->execute([$uuid]);
            return (int) $this->pdo->lastInsertId();
        }
        if (!(bool) $device['active']) {
            throw new SpinException('INVALID_DEVICE', 'Appareil désactivé.', 403);
        }
        $this->pdo->prepare('UPDATE devices SET last_seen_at = NOW(), updated_at = NOW() WHERE id = ?')->execute([$device['id']]);
        return (int) $device['id'];
    }

    private function selectWeighted(array $gifts): array
    {
        $total = array_sum(array_map(static fn(array $gift): int => max(0, (int) $gift['probability_weight']), $gifts));
        if ($total < 1) {
            throw new SpinException('NO_AVAILABLE_GIFTS', 'Aucun résultat pondéré n’est disponible.', 409);
        }
        $pick = random_int(1, $total);
        foreach ($gifts as $gift) {
            $pick -= max(0, (int) $gift['probability_weight']);
            if ($pick <= 0) {
                return $gift;
            }
        }
        throw new SpinException('SERVER_ERROR', 'Sélection impossible.', 500);
    }

    private function createWinner(int $spinId, int $participantId, int $giftId): string
    {
        $stmt = $this->pdo->prepare("INSERT INTO winners (spin_id, participant_id, gift_id, reference_code, status, won_at, created_at, updated_at) VALUES (?, ?, ?, ?, 'won', NOW(), NOW(), NOW())");
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $reference = 'WIN-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
            try {
                $stmt->execute([$spinId, $participantId, $giftId, $reference]);
                return $reference;
            } catch (PDOException $e) {
                if ($e->getCode() !== '23000') {
                    throw $e;
                }
            }
        }
        throw new SpinException('SERVER_ERROR', 'Impossible de générer une référence unique.', 500);
    }
}
