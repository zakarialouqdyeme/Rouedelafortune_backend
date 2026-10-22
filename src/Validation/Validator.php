<?php

namespace App\Validation;

final class Validator
{
    public static function name(mixed $value): ?string
    {
        $value = trim((string) $value);
        $length = function_exists('mb_strlen') ? mb_strlen($value) : strlen($value);
        return $length >= 2 && $length <= 120 ? $value : null;
    }

    public static function email(mixed $value): ?string
    {
        $value = strtolower(trim((string) $value));
        return filter_var($value, FILTER_VALIDATE_EMAIL) ? $value : null;
    }
}
