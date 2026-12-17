<?php

namespace App\Services;

final class Money
{
    public static function cents(string|int|float $value): int
    {
        return (int) round((float) $value * 100);
    }
    public static function format(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
}
