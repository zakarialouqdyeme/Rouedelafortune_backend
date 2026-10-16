<?php

namespace App\Repositories;

use PDO;

final class WinnerRepository
{
    public function __construct(private PDO $pdo) {}

    public function count(array $filters): int
    {
        [$where, $arguments] = $this->filters($filters);
        $statement = $this->pdo->prepare(
            "SELECT COUNT(*) FROM winners w
             JOIN participants p ON p.id = w.participant_id
             JOIN gifts g ON g.id = w.gift_id
             {$where}"
        );
        $statement->execute($arguments);
        return (int) $statement->fetchColumn();
    }

    public function paginated(array $filters, int $limit, int $offset): array
    {
        [$where, $arguments] = $this->filters($filters);
        $statement = $this->pdo->prepare($this->selectSql() . " {$where} ORDER BY w.won_at DESC, w.id DESC LIMIT {$limit} OFFSET {$offset}");
        $statement->execute($arguments);
        return $statement->fetchAll();
    }

    public function allForExport(array $filters): array
    {
        [$where, $arguments] = $this->filters($filters);
        $statement = $this->pdo->prepare($this->selectSql() . " {$where} ORDER BY w.won_at DESC, w.id DESC");
        $statement->execute($arguments);
        return $statement->fetchAll();
    }

    private function selectSql(): string
    {
        return "SELECT w.id, w.reference_code, w.status, w.won_at, w.confirmed_at, w.collected_at,
                       p.full_name, p.phone_original, p.phone_normalized,
                       g.name AS gift_name, s.participation_id,
                       COALESCE(NULLIF(d.name, ''), d.device_uuid, 'Sans appareil') AS device_name
                FROM winners w
                JOIN participants p ON p.id = w.participant_id
                JOIN gifts g ON g.id = w.gift_id
                JOIN spins s ON s.id = w.spin_id
                LEFT JOIN devices d ON d.id = s.device_id";
    }

    private function filters(array $input): array
    {
        $conditions = [];
        $arguments = [];
        $search = trim((string) ($input['q'] ?? ''));
        if ($search !== '') {
            $conditions[] = '(w.reference_code LIKE ? OR p.full_name LIKE ? OR p.phone_original LIKE ? OR p.phone_normalized LIKE ? OR g.name LIKE ?)';
            $like = '%' . $search . '%';
            array_push($arguments, $like, $like, $like, $like, $like);
        }

        $status = (string) ($input['status'] ?? '');
        if (in_array($status, ['won', 'confirmed', 'collected', 'cancelled'], true)) {
            $conditions[] = 'w.status = ?';
            $arguments[] = $status;
        }

        $giftId = filter_var($input['gift_id'] ?? $input['gift'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($giftId !== false && $giftId !== null) {
            $conditions[] = 'w.gift_id = ?';
            $arguments[] = $giftId;
        }

        $singleDate = $this->date($input['date'] ?? null);
        $dateFrom = $this->date($input['date_from'] ?? null);
        $dateTo = $this->date($input['date_to'] ?? null);
        if ($singleDate !== null) {
            $conditions[] = 'DATE(w.won_at) = ?';
            $arguments[] = $singleDate;
        } else {
            if ($dateFrom !== null) {
                $conditions[] = 'w.won_at >= ?';
                $arguments[] = $dateFrom . ' 00:00:00';
            }
            if ($dateTo !== null) {
                $conditions[] = 'w.won_at < DATE_ADD(?, INTERVAL 1 DAY)';
                $arguments[] = $dateTo;
            }
        }

        return [$conditions ? 'WHERE ' . implode(' AND ', $conditions) : '', $arguments];
    }

    private function date(mixed $value): ?string
    {
        $value = (string) $value;
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $date && $date->format('Y-m-d') === $value ? $value : null;
    }
}
