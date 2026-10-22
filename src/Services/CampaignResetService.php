<?php

namespace App\Services;

use Closure;
use PDO;
use Throwable;

final class CampaignResetService
{
    private const TABLES = [
        'receipts',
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
        private ?ReceiptStorage $receiptStorage = null,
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
        $receiptPaths=[];
        try {
            CampaignLockService::acquire($this->pdo);
            $this->pdo->prepare("UPDATE settings SET setting_value='1' WHERE setting_key=?")
                ->execute([CampaignLockService::KEY]);

            // Counts are taken after all in-flight spins have committed and while new
            // spins are waiting on the same row lock.
            $counts = $this->preview();
            foreach (self::TABLES as $table) {
                if($table==='receipts')$receiptPaths=$this->pdo->query('SELECT private_path FROM receipts')->fetchAll(PDO::FETCH_COLUMN);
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
            $storage=$this->receiptStorage??new ReceiptStorage();foreach($receiptPaths as$path)$storage->delete((string)$path);
            return $counts;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }
}
