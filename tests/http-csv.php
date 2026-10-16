<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') exit(1);
require dirname(__DIR__) . '/src/bootstrap.php';

use App\Config\Config;
use App\Database\Connection;

if (!extension_loaded('curl')) {
    fwrite(STDERR, "SKIP: curl extension is required.\n");
    exit(2);
}

$pdo = Connection::get();
$baseUrl = rtrim((string) Config::get('app.url'), '/');
$suffix = bin2hex(random_bytes(5));
$email = "csv-test-{$suffix}@example.invalid";
$password = bin2hex(random_bytes(12)) . '!Aa1';
$cookieFile = tempnam(sys_get_temp_dir(), 'roue-csv-cookie-');
$participantIds = [];
$participationIds = [];
$spinIds = [];
$winnerIds = [];

function csvRequest(string $url, string $cookieFile, ?array $post = null): array
{
    $curl = curl_init($url);
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_COOKIEJAR => $cookieFile, CURLOPT_COOKIEFILE => $cookieFile, CURLOPT_TIMEOUT => 15]);
    if ($post !== null) { curl_setopt($curl, CURLOPT_POST, true); curl_setopt($curl, CURLOPT_POSTFIELDS, $post); }
    $response = curl_exec($curl);
    if ($response === false) throw new RuntimeException(curl_error($curl));
    $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $headerSize = curl_getinfo($curl, CURLINFO_HEADER_SIZE);
    curl_close($curl);
    return [$status, substr($response, 0, $headerSize), substr($response, $headerSize)];
}

function csvCsrf(string $html): string
{
    if (!preg_match('/name="_csrf" value="([a-f0-9]{64})"/', $html, $matches)) throw new RuntimeException('CSRF token not found.');
    return $matches[1];
}

try {
    $pdo->prepare('INSERT INTO admins(name,email,password_hash,role,active,created_at,updated_at) VALUES(?,?,?,?,1,NOW(),NOW())')->execute(['CSV Test', $email, password_hash($password, PASSWORD_DEFAULT), 'super_admin']);
    $adminId = (int) $pdo->lastInsertId();
    $giftId = (int) $pdo->query('SELECT id FROM gifts WHERE is_no_prize=0 ORDER BY id LIMIT 1')->fetchColumn();
    if (!$giftId) throw new RuntimeException('Physical seed gift missing.');

    $participant = $pdo->prepare('INSERT INTO participants(full_name,phone_original,phone_normalized,created_at,updated_at) VALUES(?,?,?,NOW(),NOW())');
    $participation = $pdo->prepare("INSERT INTO participations(participant_id,phone_normalized,status,reserved_at,completed_at,created_at,updated_at) VALUES(?,?,'completed',NOW(),NOW(),NOW(),NOW())");
    $spin = $pdo->prepare("INSERT INTO spins(participant_id,participation_id,gift_id,result,created_at) VALUES(?,?,?,'winner',NOW())");
    $winner = $pdo->prepare("INSERT INTO winners(spin_id,participant_id,gift_id,reference_code,status,won_at,collected_at,created_at,updated_at) VALUES(?,?,?,?,'collected',NOW(),NOW(),NOW(),NOW())");
    for ($index = 0; $index < 26; $index++) {
        $phone = '2126' . str_pad((string) (80000000 + $index), 8, '0', STR_PAD_LEFT);
        $name = $index === 0 ? '=1+1' : 'Élodie Export ' . $index;
        $participant->execute([$name, '06' . substr($phone, 4), $phone]);
        $participantIds[] = $participantId = (int) $pdo->lastInsertId();
        $participation->execute([$participantId, $phone]);
        $participationIds[] = $participationId = (int) $pdo->lastInsertId();
        $spin->execute([$participantId, $participationId, $giftId]);
        $spinIds[] = $spinId = (int) $pdo->lastInsertId();
        $winner->execute([$spinId, $participantId, $giftId, 'WIN-CSV-' . $suffix . '-' . $index]);
        $winnerIds[] = (int) $pdo->lastInsertId();
    }

    [$unauthorizedStatus, $unauthorizedHeaders] = csvRequest($baseUrl . '/admin/winners/export', $cookieFile);
    if ($unauthorizedStatus !== 302 || !str_contains($unauthorizedHeaders, '/admin/login')) throw new RuntimeException('Unauthorized export was not rejected.');

    [, , $loginHtml] = csvRequest($baseUrl . '/admin/login', $cookieFile);
    [$loginStatus] = csvRequest($baseUrl . '/admin/login', $cookieFile, ['_csrf' => csvCsrf($loginHtml), 'email' => $email, 'password' => $password]);
    if ($loginStatus !== 302) throw new RuntimeException('Temporary CSV admin login failed.');

    $query = http_build_query(['status' => 'collected', 'gift_id' => $giftId, 'date_from' => date('Y-m-d'), 'date_to' => date('Y-m-d')]);
    [$status, $headers, $body] = csvRequest($baseUrl . '/admin/winners/export?' . $query, $cookieFile);
    if ($status !== 200 || !str_contains(strtolower($headers), 'content-type: text/csv') || !str_contains(strtolower($headers), 'content-disposition: attachment; filename="gagnants-')) throw new RuntimeException('CSV response headers are invalid.');
    if (!str_starts_with($body, "\xEF\xBB\xBF")) throw new RuntimeException('CSV UTF-8 BOM is missing.');

    $stream = fopen('php://temp', 'w+b');
    fwrite($stream, substr($body, 3));
    rewind($stream);
    $rows = [];
    while (($row = fgetcsv($stream, null, ';')) !== false) $rows[] = $row;
    fclose($stream);
    if (count($rows) !== 27) throw new RuntimeException('CSV export applied pagination or returned the wrong filtered count.');
    if ($rows[0] !== ['Référence','Nom','Téléphone','Cadeau','Statut','Date du gain','Date de confirmation','Date de récupération','Appareil','ID gagnant','ID participation']) throw new RuntimeException('CSV columns are invalid.');
    $names = array_column(array_slice($rows, 1), 1);
    if (!in_array("'=1+1", $names, true) || !in_array('Élodie Export 1', $names, true)) throw new RuntimeException('CSV encoding or formula neutralization failed.');

    echo "HTTP CSV tests passed: auth, headers, BOM, French text, formula safety, filters, and 26 unpaginated rows.\n";
} finally {
    foreach ([['winners', $winnerIds], ['spins', $spinIds], ['participations', $participationIds], ['participants', $participantIds]] as [$table, $ids]) {
        if ($ids) {
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $pdo->prepare("DELETE FROM {$table} WHERE id IN ({$placeholders})")->execute($ids);
        }
    }
    if (isset($adminId)) $pdo->prepare('DELETE FROM admins WHERE id=?')->execute([$adminId]);
    if (is_string($cookieFile) && is_file($cookieFile)) @unlink($cookieFile);
}
