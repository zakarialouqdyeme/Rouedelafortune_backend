<?php

namespace App\Services;

use InvalidArgumentException;

final class PhoneNormalizer
{
    public function normalize(string $phone): string
    {
        $phone = trim($phone);
        if ($phone === '' || strlen($phone) > 50 || !preg_match('/^\+?[0-9\s().-]+$/', $phone)) {
            throw new InvalidArgumentException('Numéro de téléphone marocain invalide.');
        }
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if (str_starts_with($digits, '00212')) {
            $digits = substr($digits, 2);
        }
        if (preg_match('/^0([67]\d{8})$/', $digits, $match)) {
            $digits = '212' . $match[1];
        }
        if (!preg_match('/^212[67]\d{8}$/', $digits)) {
            throw new InvalidArgumentException('Numéro de téléphone marocain invalide.');
        }
        return $digits;
    }
}
