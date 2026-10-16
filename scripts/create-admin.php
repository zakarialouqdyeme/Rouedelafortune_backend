<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/src/bootstrap.php';

use App\Database\Connection;

if ($argc < 4) {
    fwrite(STDERR, "Usage: php scripts/create-admin.php \"Nom\" email@example.com \"mot-de-passe-long\" [super_admin|admin|staff]\n");
    exit(1);
}

[$script, $name, $email, $password] = $argv;
$role = $argv[4] ?? 'super_admin';
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 12 || !in_array($role, ['super_admin', 'admin', 'staff'], true)) {
    fwrite(STDERR, "Email invalide, mot de passe inférieur à 12 caractères, ou rôle invalide.\n");
    exit(1);
}

$stmt = Connection::get()->prepare('INSERT INTO admins (name, email, password_hash, role, active, created_at, updated_at) VALUES (?, ?, ?, ?, 1, NOW(), NOW())');
$stmt->execute([$name, strtolower($email), password_hash($password, PASSWORD_DEFAULT), $role]);
fwrite(STDOUT, "Administrateur créé avec succès.\n");
