<?php

namespace App\Services;

final class PrizeDistributionService
{
    public const RANDOM = 'random_probability';
    public const FIXED = 'fixed_quota_20';

    public static function randomOutcome(?int $roll = null): string
    {
        $roll ??= random_int(1, 100);
        if ($roll < 1 || $roll > 100) throw new \InvalidArgumentException('Le tirage doit être compris entre 1 et 100.');
        if ($roll <= 5) return 'apron';
        if ($roll <= 15) return 'trivet';
        return 'base';
    }

    public static function shuffledBatch(): array
    {
        $items = array_merge(array_fill(0, 17, 'base'), ['apron'], array_fill(0, 2, 'trivet'));
        for ($i = count($items) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$items[$i], $items[$j]] = [$items[$j], $items[$i]];
        }
        return $items;
    }
}
