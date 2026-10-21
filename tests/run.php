<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

use App\Services\PhoneNormalizer;
use App\Services\CsvService;
use App\Services\LocationService;
use App\Services\PrizeDistributionService;

$normalizer = new PhoneNormalizer();
$cases = [
    ['0612345678', '212612345678'],
    ['06 12 34 56 78', '212612345678'],
    ['+212612345678', '212612345678'],
    ['00212612345678', '212612345678'],
    ['212612345678', '212612345678'],
    ['0712345678', '212712345678'],
];
$failures = 0;
foreach ($cases as [$input, $expected]) {
    $actual = $normalizer->normalize($input);
    if ($actual !== $expected) {
        fwrite(STDERR, "FAIL {$input}: expected {$expected}, got {$actual}\n");
        $failures++;
    }
}
foreach (['', '123', '0512345678', '212812345678', '06123456789', 'abc0612345678'] as $invalid) {
    try {
        $normalizer->normalize($invalid);
        fwrite(STDERR, "FAIL invalid accepted: {$invalid}\n");
        $failures++;
    } catch (InvalidArgumentException) {
    }
}
if ($failures) {
    fwrite(STDERR, "{$failures} test(s) failed.\n");
    exit(1);
}
fwrite(STDOUT, "Phone normalization tests passed (" . (count($cases) + 6) . " assertions).\n");

$csvCases = [
    '=1+1' => "'=1+1",
    '+SUM(A1:A2)' => "'+SUM(A1:A2)",
    '-2+3' => "'-2+3",
    '@danger' => "'@danger",
    '  =cmd' => "'  =cmd",
    'Élodie' => 'Élodie',
    '212612345678' => '212612345678',
];
foreach ($csvCases as $input => $expected) {
    if (CsvService::spreadsheetSafe($input) !== $expected) {
        fwrite(STDERR, "FAIL CSV sanitization: {$input}\n");
        exit(1);
    }
}
fwrite(STDOUT, "CSV sanitization tests passed (" . count($csvCases) . " assertions).\n");

$boundaries = [1=>'apron',5=>'apron',6=>'trivet',15=>'trivet',16=>'base',100=>'base'];
foreach ($boundaries as $roll=>$expected) {
    if (PrizeDistributionService::randomOutcome($roll) !== $expected) { fwrite(STDERR,"FAIL random boundary {$roll}.\n"); exit(1); }
}
$batch = PrizeDistributionService::shuffledBatch();
$counts = array_count_values($batch);
if (count($batch)!==20 || ($counts['base']??0)!==17 || ($counts['apron']??0)!==1 || ($counts['trivet']??0)!==2) {
    fwrite(STDERR,"FAIL fixed batch quota.\n"); exit(1);
}
$url = LocationService::normalizeFrontendUrl('https://example.com/deployment/subfolder');
if ($url !== 'https://example.com/deployment/subfolder/') { fwrite(STDERR,"FAIL frontend URL normalization.\n"); exit(1); }
if (LocationService::normalizeFrontendUrl('https://example.com/') !== 'https://example.com/') { fwrite(STDERR,"FAIL root frontend URL normalization.\n"); exit(1); }
foreach (['javascript:alert(1)','https://user:pass@example.com/','https://example.com/?x=1','https://example.com/#x'] as $invalidUrl) {
    try { LocationService::normalizeFrontendUrl($invalidUrl); fwrite(STDERR,"FAIL unsafe URL accepted.\n"); exit(1); } catch (InvalidArgumentException) {}
}
fwrite(STDOUT,"Prize distribution and frontend URL tests passed.\n");

$seedSql = file_get_contents(BASE_PATH . '/database/seed.sql');
preg_match_all("/\('Marjane [^']+','[^']+','([A-Za-z0-9_-]{24})',1,NOW\(\),NOW\(\)\)/u", (string) $seedSql, $seedLocations);
if (count($seedLocations[1] ?? []) !== 10 || count(array_unique($seedLocations[1])) !== 10) {
    fwrite(STDERR,"FAIL ten unique seeded location codes.\n"); exit(1);
}
fwrite(STDOUT,"Location seed test passed (10 unique codes).\n");

$totals = ['participants' => 0, 'spins' => 0, 'winners' => 0, 'no_prize' => 0, 'collected' => 0, 'remaining' => 0];
$byDay = [];
$byGift = [];
$byDevice = [];
$byLocation = [];
ob_start();
require BASE_PATH . '/src/Views/admin/statistics.php';
$statisticsHtml = ob_get_clean();
if (!str_contains($statisticsHtml, '0 %') || !str_contains($statisticsHtml, 'Aucune donnée disponible pour le moment.')) {
    fwrite(STDERR, "FAIL empty statistics rendering.\n");
    exit(1);
}
fwrite(STDOUT, "Empty statistics rendering test passed.\n");
