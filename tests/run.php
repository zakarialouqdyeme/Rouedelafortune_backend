<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

use App\Services\PhoneNormalizer;
use App\Services\CsvService;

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

$totals = ['participants' => 0, 'spins' => 0, 'winners' => 0, 'no_prize' => 0, 'collected' => 0, 'remaining' => 0];
$byDay = [];
$byGift = [];
$byDevice = [];
ob_start();
require BASE_PATH . '/src/Views/admin/statistics.php';
$statisticsHtml = ob_get_clean();
if (!str_contains($statisticsHtml, '0 %') || !str_contains($statisticsHtml, 'Aucune donnée disponible pour le moment.')) {
    fwrite(STDERR, "FAIL empty statistics rendering.\n");
    exit(1);
}
fwrite(STDOUT, "Empty statistics rendering test passed.\n");
