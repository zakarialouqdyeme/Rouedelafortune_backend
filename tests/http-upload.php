<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require dirname(__DIR__) . '/src/bootstrap.php';

use App\Config\Config;
use App\Database\Connection;
use App\Services\UploadService;

if (!extension_loaded('curl') || !extension_loaded('gd')) {
    fwrite(STDERR, "SKIP: curl and GD extensions are required.\n");
    exit(2);
}

$pdo = Connection::get();
$baseUrl = rtrim((string) Config::get('app.url'), '/');
$suffix = bin2hex(random_bytes(5));
$email = "upload-test-{$suffix}@example.invalid";
$password = bin2hex(random_bytes(12)) . '!Aa1';
$giftName = "Upload test {$suffix}";
$cookieFile = tempnam(sys_get_temp_dir(), 'roue-cookie-');
$temporaryFiles = [];
$giftId = null;
$noImageGiftId = null;
$currentImage = null;

function request(string $url, string $cookieFile, ?array $post = null): array
{
    $curl = curl_init($url);
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_COOKIEJAR => $cookieFile,
        CURLOPT_COOKIEFILE => $cookieFile,
        CURLOPT_TIMEOUT => 15,
    ]);
    if ($post !== null) {
        curl_setopt($curl, CURLOPT_POST, true);
        curl_setopt($curl, CURLOPT_POSTFIELDS, $post);
    }
    $response = curl_exec($curl);
    if ($response === false) {
        throw new RuntimeException('HTTP request failed: ' . curl_error($curl));
    }
    $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $headerSize = curl_getinfo($curl, CURLINFO_HEADER_SIZE);
    curl_close($curl);
    return [$status, substr($response, 0, $headerSize), substr($response, $headerSize)];
}

function csrf(string $html): string
{
    if (!preg_match('/name="_csrf" value="([a-f0-9]{64})"/', $html, $matches)) {
        throw new RuntimeException('CSRF token not found.');
    }
    return $matches[1];
}

function imageFixture(string $format): string
{
    $file = tempnam(sys_get_temp_dir(), 'roue-image-') . '.' . $format;
    if ($format === 'webp') {
        file_put_contents($file, base64_decode('UklGRiIAAABXRUJQVlA4ICAAAAAwAQCdASoBAAEALmk0mk0iIiIiIgBoSywA'));
        return $file;
    }
    $image = imagecreatetruecolor(8, 8);
    imagefilledrectangle($image, 0, 0, 7, 7, imagecolorallocate($image, 15, 118, 110));
    $function = ['jpg' => 'imagejpeg', 'png' => 'imagepng'][$format];
    $function($image, $file);
    imagedestroy($image);
    return $file;
}

try {
    $pdo->prepare('INSERT INTO admins(name,email,password_hash,role,active,created_at,updated_at) VALUES(?,?,?,?,1,NOW(),NOW())')
        ->execute(['Upload Test', $email, password_hash($password, PASSWORD_DEFAULT), 'super_admin']);
    $adminId = (int) $pdo->lastInsertId();

    [, , $loginHtml] = request($baseUrl . '/admin/login', $cookieFile);
    [$status] = request($baseUrl . '/admin/login', $cookieFile, ['_csrf' => csrf($loginHtml), 'email' => $email, 'password' => $password]);
    if ($status !== 302) throw new RuntimeException('Temporary admin login failed.');

    [, , $formHtml] = request($baseUrl . '/admin/gift-form', $cookieFile);
    if (str_contains($formHtml, 'name="probability_weight"') || str_contains($formHtml, 'name="is_no_prize"')) throw new RuntimeException('Legacy prize fields are still exposed in the gift form.');
    $token = csrf($formHtml);
    [$status] = request($baseUrl . '/admin/gift-form', $cookieFile, ['_csrf' => $token, 'name' => $giftName . ' no image', 'display_order' => '999', 'active' => '1']);
    if ($status !== 302) throw new RuntimeException('Gift creation without image failed.');
    $noImageLookup = $pdo->prepare('SELECT id,image_path,probability_weight,is_no_prize FROM gifts WHERE name=?');
    $noImageLookup->execute([$giftName . ' no image']);
    $noImageGift = $noImageLookup->fetch();
    if (!$noImageGift || $noImageGift['image_path'] !== null) throw new RuntimeException('Gift without image has an unexpected image path.');
    if ((int)$noImageGift['probability_weight'] !== 1 || (int)$noImageGift['is_no_prize'] !== 0) throw new RuntimeException('New gift did not use safe legacy column defaults.');
    $noImageGiftId = (int) $noImageGift['id'];

    [, , $formHtml] = request($baseUrl . '/admin/gift-form', $cookieFile);
    $token = csrf($formHtml);
    $temporaryFiles[] = $png = imageFixture('png');
    [$status] = request($baseUrl . '/admin/gift-form', $cookieFile, ['_csrf' => $token, 'name' => $giftName, 'display_order' => '999', 'active' => '1', 'image' => new CURLFile($png, 'image/png', 'fixture.png')]);
    if ($status !== 302) throw new RuntimeException('PNG gift creation failed.');

    $find = $pdo->prepare('SELECT id,image_path,probability_weight,is_no_prize FROM gifts WHERE name=?');
    $find->execute([$giftName]);
    $gift = $find->fetch();
    if (!$gift || !preg_match('#^uploads/gifts/[a-f0-9]{32}\.png$#', $gift['image_path'])) throw new RuntimeException('PNG relative DB path is invalid.');
    $giftId = (int) $gift['id'];
    $currentImage = $gift['image_path'];
    $pdo->prepare('UPDATE gifts SET probability_weight=37,is_no_prize=1 WHERE id=?')->execute([$giftId]);
    [$imageStatus] = request($baseUrl . '/' . $currentImage, $cookieFile);
    if ($imageStatus !== 200) throw new RuntimeException('Uploaded PNG is not publicly readable.');

    foreach (['jpg' => 'image/jpeg', 'webp' => 'image/webp'] as $format => $mime) {
        $oldImage = $currentImage;
        [, , $formHtml] = request($baseUrl . '/admin/gift-form?id=' . $giftId, $cookieFile);
        $temporaryFiles[] = $fixture = imageFixture($format);
        [$status] = request($baseUrl . '/admin/gift-form?id=' . $giftId, $cookieFile, ['_csrf' => csrf($formHtml), 'id' => (string) $giftId, 'name' => $giftName, 'display_order' => '999', 'active' => '1', 'image' => new CURLFile($fixture, $mime, 'fixture.' . $format)]);
        if ($status !== 302) throw new RuntimeException(strtoupper($format) . ' replacement failed.');
        $find->execute([$giftName]);
        $currentImage = $find->fetch()['image_path'];
        if (!str_ends_with($currentImage, '.' . $format) || is_file(BASE_PATH . '/public/' . $oldImage)) throw new RuntimeException(strtoupper($format) . ' replacement cleanup failed.');
    }

    [, , $formHtml] = request($baseUrl . '/admin/gift-form?id=' . $giftId, $cookieFile);
    if (!str_contains($formHtml, $baseUrl . '/' . $currentImage)) throw new RuntimeException('Existing image preview URL is invalid.');
    [$status] = request($baseUrl . '/admin/gift-form?id=' . $giftId, $cookieFile, ['_csrf' => csrf($formHtml), 'id' => (string) $giftId, 'name' => $giftName, 'probability_weight' => '999', 'is_no_prize' => '0', 'display_order' => '999', 'active' => '1']);
    $find->execute([$giftName]);
    $preservedGift=$find->fetch();
    if ($status !== 302 || $preservedGift['image_path'] !== $currentImage) throw new RuntimeException('Edit without image did not preserve the old image.');
    if ((int)$preservedGift['probability_weight'] !== 37 || (int)$preservedGift['is_no_prize'] !== 1) throw new RuntimeException('Gift edit overwrote legacy prize fields.');

    $temporaryFiles[] = $invalid = tempnam(sys_get_temp_dir(), 'roue-invalid-');
    file_put_contents($invalid, '<?php echo "not an image";');
    [, , $formHtml] = request($baseUrl . '/admin/gift-form?id=' . $giftId, $cookieFile);
    [, , $invalidHtml] = request($baseUrl . '/admin/gift-form?id=' . $giftId, $cookieFile, ['_csrf' => csrf($formHtml), 'id' => (string) $giftId, 'name' => $giftName, 'display_order' => '999', 'active' => '1', 'image' => new CURLFile($invalid, 'application/x-php', 'invalid.php')]);
    if (!str_contains($invalidHtml, 'Format d’image invalide')) throw new RuntimeException('Unsupported image was not rejected.');

    $temporaryFiles[] = $oversized = tempnam(sys_get_temp_dir(), 'roue-large-');
    $large = fopen($oversized, 'wb');
    ftruncate($large, ((int) Config::get('app.upload_max_bytes', 5242880)) + 1);
    fclose($large);
    [, , $formHtml] = request($baseUrl . '/admin/gift-form?id=' . $giftId, $cookieFile);
    [, , $largeHtml] = request($baseUrl . '/admin/gift-form?id=' . $giftId, $cookieFile, ['_csrf' => csrf($formHtml), 'id' => (string) $giftId, 'name' => $giftName, 'display_order' => '999', 'active' => '1', 'image' => new CURLFile($oversized, 'image/png', 'large.png')]);
    if (!str_contains($largeHtml, 'Image trop volumineuse')) throw new RuntimeException('Oversized image was not rejected.');

    echo "HTTP gift-form/upload tests passed: hidden legacy fields, legacy-value preservation, defaults, no-image gift, PNG, JPG, WebP, preview URL, replacement cleanup, unchanged edit, invalid type, size limit, relative path, public URL.\n";
} finally {
    if ($giftId !== null) {
        $pdo->prepare('DELETE FROM gifts WHERE id=?')->execute([$giftId]);
        (new UploadService())->deleteManagedImage($currentImage, 'gifts');
    }
    if ($noImageGiftId !== null) {
        $pdo->prepare('DELETE FROM gifts WHERE id=?')->execute([$noImageGiftId]);
    }
    if (isset($adminId)) {
        $pdo->prepare('DELETE FROM admins WHERE id=?')->execute([$adminId]);
    }
    foreach ($temporaryFiles as $file) {
        if (is_file($file)) @unlink($file);
    }
    if (is_string($cookieFile) && is_file($cookieFile)) @unlink($cookieFile);
}
