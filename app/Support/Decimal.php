<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

final class Decimal
{
    public static function input(mixed $value, int $scale = 2): string
    {
        $value = str_replace(',', '.', (string) $value);
        if (! preg_match('/^\d{1,11}(?:\.\d{1,'.$scale.'})?$/D', $value)) {
            throw ValidationException::withMessages(['amount' => 'Gunakan angka positif, maksimal '.$scale.' angka desimal.']);
        }

        return bcadd($value, '0', $scale);
    }

    public static function round(string $value, int $scale = 2): string
    {
        $step = '0.'.str_repeat('0', $scale).'5';

        return bcadd($value, str_starts_with($value, '-') ? '-'.$step : $step, $scale);
    }

    public static function total(string $quantity, string $price): string
    {
        $total = self::round(bcmul($quantity, $price, 8));
        if (bccomp($total, '9999999999999999.99', 2) > 0) {
            throw ValidationException::withMessages(['amount' => 'Nilai baris melebihi batas nominal yang didukung.']);
        }

        return $total;
    }

    public static function sum(iterable $values, int $scale = 2): string
    {
        $sum = '0';
        foreach ($values as $value) {
            $sum = bcadd($sum, (string) $value, $scale);
        }

        return bcadd($sum, '0', $scale);
    }
}
