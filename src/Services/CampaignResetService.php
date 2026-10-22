<?php

namespace App\Services;

use Closure;
use PDO;
use Throwable;

final class CampaignResetService
{
    private const TABLES = [
        'spin_awards',
        'fixed_batch_positions',
        'fixed_batches',
        'winners',
        'spins',
        'participations',
        'participants',
        'gift_daily_stock',
    ];

    public function __construct(
        private PDO $pdo,
        private AuditService $audit,
        private ?Closure $failureHook = null,
    ) {}

    public function preview(): array
    {
        $counts = [];
        foreach (self::TABLES as $table) {
            $counts[$table] = (int) $this->pdo->query("SELECT COUNT(*) FROM {$table}")->fetchColumn();
        }
        return $counts;
    }

    public function reset(): array
    {
        $this->pdo->beginTransaction();
        try {
            CampaignLockService::acquire($this->pdo);
            $this->pdo->prepare("UPDATE settings SET setting_value='1' WHERE setting_key=?")
                ->execute([CampaignLockService::KEY]);

            // Counts are taken after all in-flight spins have committed and while new
            // spins are waiting on the same row lock.
            $counts = $this->preview();
            foreach (self::TABLES as $table) {
                $this->pdo->exec("DELETE FROM {$table}");
                if ($this->failureHook !== null) {
                    ($this->failureHook)($table);
                }
            }

            $this->pdo->prepare("UPDATE settings SET setting_value='0',updated_at=NOW() WHERE setting_key=?")
                ->execute([CampaignLockService::KEY]);
            $this->audit->log('campaign_data_reset', 'campaign', null, [
                'status' => 'success',
                'deleted_counts' => $counts,
            ]);
            $this->pdo->commit();
            return $counts;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }
}
