<?php

namespace App\Services;

final class CsvService
{
    public static function spreadsheetSafe(mixed $value): string
    {
        $value = (string) ($value ?? '');
        return preg_match('/^\s*[=+\-@]/u', $value) ? "'" . $value : $value;
    }
}
