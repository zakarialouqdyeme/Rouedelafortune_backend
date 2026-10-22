<?php

namespace App\Services;

use App\Auth\Session;
use PDO;

final class AuditService
{
    public function __construct(private PDO $pdo) {}

    public function log(string $action, string $entityType, ?int $entityId = null, array $details = []): void
    {
        $stmt = $this->pdo->prepare('INSERT INTO admin_audit_logs (admin_id, action, entity_type, entity_id, details, created_at) VALUES (?, ?, ?, ?, ?, NOW())');
        $stmt->execute([Session::user()['id'] ?? null, $action, $entityType, $entityId, $details ? json_encode($details, JSON_UNESCAPED_UNICODE) : null]);
    }
}
