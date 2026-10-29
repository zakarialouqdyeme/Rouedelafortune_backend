<?php

namespace App\Services;

use PDO;
use Throwable;

final class SafeDeletionService
{
    public function __construct(private PDO $pdo, private AuditService $audit) {}

    public function giftDisposition(int $id): array
    {
        $gift = $this->row('SELECT id,name,image_path,active,deleted_at FROM gifts WHERE id=?', $id, 'Cadeau introuvable.');
        $activeObligations = $this->count(
            "SELECT COUNT(DISTINCT b.id) FROM fixed_batches b
             JOIN fixed_batch_positions p ON p.batch_id=b.id
             WHERE b.status='active'
             AND (p.gift_id=? OR JSON_UNQUOTE(JSON_EXTRACT(b.configuration_snapshot,'$.guaranteed_gift_id'))=?)",
            [$id, (string) $id]
        );
        $history = 0;
        foreach ([
            'SELECT COUNT(*) FROM spins WHERE gift_id=?',
            'SELECT COUNT(*) FROM winners WHERE gift_id=?',
            'SELECT COUNT(*) FROM spin_awards WHERE gift_id=?',
            'SELECT COUNT(*) FROM fixed_batch_positions WHERE gift_id=?',
            'SELECT COUNT(*) FROM gift_daily_stock WHERE gift_id=?',
        ] as $sql) {
            $history += $this->count($sql, [$id]);
        }
        return $gift + ['active_obligations' => $activeObligations, 'has_history' => $history > 0, 'mode' => $history > 0 ? 'archive' : 'delete'];
    }

    public function removeGift(int $id): array
    {
        $this->pdo->beginTransaction();
        try {
            CampaignLockService::acquire($this->pdo);
            $this->row('SELECT id FROM gifts WHERE id=? FOR UPDATE', $id, 'Cadeau introuvable.');
            $disposition = $this->giftDisposition($id);
            if ((bool) $disposition['active']) throw new \RuntimeException('Un cadeau actif ne peut pas être supprimé. Désactivez-le d’abord.');
            if ($disposition['deleted_at'] !== null) throw new \RuntimeException('Ce cadeau est déjà archivé.');
            if ((int) $disposition['active_obligations'] > 0) throw new \RuntimeException('Ce cadeau est encore requis par un lot de tirage actif. Terminez ce lot avant de le supprimer.');

            if ($disposition['mode'] === 'archive') {
                $this->pdo->prepare("UPDATE gift_probability_rules SET campaign_role='disabled',numerator=0,denominator=1,active=0,updated_at=NOW() WHERE gift_id=?")->execute([$id]);
                $this->pdo->prepare('UPDATE gifts SET active=0,deleted_at=NOW(),updated_at=NOW() WHERE id=?')->execute([$id]);
                $message = 'Cadeau archivé. Son historique est conservé.';
            } else {
                $this->pdo->prepare('DELETE FROM gift_probability_rules WHERE gift_id=?')->execute([$id]);
                $this->pdo->prepare('DELETE FROM gifts WHERE id=?')->execute([$id]);
                $message = 'Cadeau supprimé définitivement.';
            }
            $this->audit->log('gift_removed', 'gift', $id, ['mode' => $disposition['mode']]);
            $this->pdo->commit();
            return $disposition + ['message' => $message];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }

    public function locationDisposition(int $id): array
    {
        $location = $this->row('SELECT id,name,active,deleted_at FROM locations WHERE id=?', $id, 'Point de vente introuvable.');
        $history = 0;
        foreach ([
            'SELECT COUNT(*) FROM participations WHERE location_id=?',
            'SELECT COUNT(*) FROM spins WHERE location_id=?',
            'SELECT COUNT(*) FROM winners WHERE location_id=?',
            'SELECT COUNT(*) FROM gift_daily_stock WHERE location_id=?',
            'SELECT COUNT(*) FROM fixed_batches WHERE location_id=?',
        ] as $sql) {
            $history += $this->count($sql, [$id]);
        }
        return $location + ['has_history' => $history > 0, 'mode' => $history > 0 ? 'archive' : 'delete'];
    }

    public function removeLocation(int $id): array
    {
        $this->pdo->beginTransaction();
        try {
            $this->row('SELECT id FROM locations WHERE id=? FOR UPDATE', $id, 'Point de vente introuvable.');
            $disposition = $this->locationDisposition($id);
            if ((bool) $disposition['active']) throw new \RuntimeException('Un point de vente actif ne peut pas être supprimé. Désactivez-le d’abord.');
            if ($disposition['deleted_at'] !== null) throw new \RuntimeException('Ce point de vente est déjà archivé.');
            if ($disposition['mode'] === 'archive') {
                $this->pdo->prepare('UPDATE locations SET active=0,deleted_at=NOW(),updated_at=NOW() WHERE id=?')->execute([$id]);
                $message = 'Point de vente archivé. Son historique et son ancien code sont conservés.';
            } else {
                $this->pdo->prepare('DELETE FROM gift_probability_rules WHERE location_id=?')->execute([$id]);
                $this->pdo->prepare('DELETE FROM locations WHERE id=?')->execute([$id]);
                $message = 'Point de vente supprimé définitivement.';
            }
            $this->audit->log('location_removed', 'location', $id, ['mode' => $disposition['mode']]);
            $this->pdo->commit();
            return $disposition + ['message' => $message];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }

    private function row(string $sql, int $id, string $message): array
    {
        $stmt = $this->pdo->prepare($sql); $stmt->execute([$id]); $row = $stmt->fetch();
        if (!$row) throw new \RuntimeException($message);
        return $row;
    }

    private function count(string $sql, array $args): int
    {
        $stmt = $this->pdo->prepare($sql); $stmt->execute($args); return (int) $stmt->fetchColumn();
    }
}
