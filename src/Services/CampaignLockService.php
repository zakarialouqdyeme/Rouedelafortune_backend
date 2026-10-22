<?php

namespace App\Services;

use PDO;

/**
 * A transaction-scoped application mutex shared by spins and campaign resets.
 */
final class CampaignLockService
{
    public const KEY = 'campaign_reset_lock';

    public static function acquire(PDO $pdo): void
    {
        if (!$pdo->inTransaction()) {
            throw new \LogicException('Le verrou de campagne requiert une transaction.');
        }

        $stmt = $pdo->prepare('SELECT setting_value FROM settings WHERE setting_key=? FOR UPDATE');
        $stmt->execute([self::KEY]);
        $value = $stmt->fetchColumn();
        if ($value === false) {
            $pdo->prepare("INSERT INTO settings (setting_key,setting_value,updated_at) VALUES (?,'0',NOW())")
                ->execute([self::KEY]);
            $value = '0';
        }
        if ((string) $value !== '0') {
            throw new SpinException('CAMPAIGN_MAINTENANCE', 'La campagne est momentanément en maintenance.', 503);
        }
    }
}
