<?php

namespace App\Services;

use App\Models\ProductGrade;
use App\Models\User;
use App\Support\Decimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class DailyPrices
{
    public function save(User $user, string $date, array $prices, ?array $expected = null): int
    {
        Gate::forUser($user)->authorize('set-prices');
        validator(['date' => $date, 'prices' => $prices], [
            'date' => 'required|date_format:Y-m-d|before_or_equal:today',
            'prices' => 'array|max:500',
            'prices.*' => 'array',
            'prices.*.buy' => 'nullable|string|max:20',
            'prices.*.sell' => 'nullable|string|max:20',
        ])->validate();

        return DB::transaction(function () use ($user, $date, $prices, $expected) {
            DB::table('business_locks')->where('id', 1)->lockForUpdate()->first();
            app(Warehouse::class)->openDate($date);
            $grades = ProductGrade::with('product')->findMany(array_keys($prices));
            app(Warehouse::class)->require($grades->count() === count($prices) && $grades->every(fn ($grade) => $grade->active && $grade->product->active), 'Pilih sayur dan kualitas yang masih aktif.');
            $saved = 0;
            foreach ($prices as $grade => $sides) {
                foreach (['buy', 'sell'] as $side) {
                    $input = trim((string) ($sides[$side] ?? ''));
                    if ($input === '') {
                        continue;
                    }
                    try {
                        $price = Decimal::input($input);
                    } catch (ValidationException $error) {
                        throw ValidationException::withMessages(['prices.'.$grade.'.'.$side => 'Harga harus berupa angka tanpa titik ribuan, misalnya 5000 atau 5000,50.']);
                    }
                    $keys = ['product_grade_id' => $grade, 'effective_date' => $date, 'side' => $side, 'party_id' => null];
                    $original = $expected[$grade][$side] ?? '';
                    $original = $original === '' ? null : Decimal::input($original);
                    if ($expected !== null && $original === $price) {
                        continue;
                    }
                    $previous = DB::table('price_histories')->where('product_grade_id', $grade)->where('side', $side)
                        ->whereNull('party_id')->where('effective_date', '<=', $date)
                        ->orderByDesc('effective_date')->orderByDesc('id')->first();
                    $current = $previous ? bcadd((string) $previous->price, '0', 2) : null;
                    if ($current === $price) {
                        continue;
                    }
                    if ($expected !== null && $current !== $original) {
                        throw ValidationException::withMessages(['prices.'.$grade.'.'.$side => 'Harga ini sudah diubah dari layar lain. Tutup lalu buka Harga sayur untuk memeriksa harga terbaru.']);
                    }
                    $record = $keys + ['price' => $price, 'reason' => 'Perubahan harga umum gudang', 'user_id' => $user->id, 'created_at' => now(), 'updated_at' => now()];
                    $id = DB::table('price_histories')->insertGetId($record);
                    app(Warehouse::class)->audit($user->id, 'price.daily', 'price_histories', $id, $previous ? (array) $previous : null, $record, 'Perubahan harga umum gudang');
                    $saved++;
                }
            }

            return $saved;
        }, 3);
    }
}
