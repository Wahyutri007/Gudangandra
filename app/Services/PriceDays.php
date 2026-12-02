<?php

namespace App\Services;

use App\Models\ProductGrade;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class PriceDays
{
    public function needsDecision(string $date): bool
    {
        return ! DB::table('price_days')->where('operational_date', $date)->exists()
            && ! DB::table('daily_closings')->where('operational_date', $date)->where('status', '!=', 'open')->exists()
            && ProductGrade::where('active', true)->whereHas('product', fn ($query) => $query->where('active', true))->exists();
    }

    public function choose(User $user, string $choice): object
    {
        Gate::forUser($user)->authorize('set-prices');
        validator(['choice' => $choice], ['choice' => 'required|in:carry,change,blank'])->validate();
        $date = today()->toDateString();

        return DB::transaction(function () use ($user, $choice, $date) {
            DB::table('business_locks')->where('id', 1)->lockForUpdate()->first();
            app(Warehouse::class)->openDate($date);
            if ($existing = DB::table('price_days')->where('operational_date', $date)->first()) {
                return $existing;
            }
            $copied = 0;
            if (in_array($choice, ['carry', 'change'], true)) {
                $grades = ProductGrade::where('active', true)->whereHas('product', fn ($query) => $query->where('active', true))->pluck('id');
                $current = DB::table('price_histories')->whereNull('party_id')->where('effective_date', $date)
                    ->get()->mapWithKeys(fn ($price) => [$price->product_grade_id.':'.$price->side => true]);
                $previous = DB::table('price_histories')->whereNull('party_id')->whereIn('product_grade_id', $grades)
                    ->where('effective_date', '<', $date)->orderByDesc('effective_date')->orderByDesc('id')->get()
                    ->unique(fn ($price) => $price->product_grade_id.':'.$price->side);
                $prices = [];
                foreach ($previous as $price) {
                    if (! isset($current[$price->product_grade_id.':'.$price->side])) {
                        $prices[$price->product_grade_id][$price->side] = (string) $price->price;
                    }
                }
                foreach (array_chunk($prices, 500, true) as $batch) {
                    $copied += app(DailyPrices::class)->save($user, $date, $batch);
                }
            }
            $record = ['operational_date' => $date, 'choice' => $choice, 'user_id' => $user->id, 'copied_prices' => $copied, 'reviewed_at' => now()];
            $id = DB::table('price_days')->insertGetId($record);
            app(Warehouse::class)->audit($user->id, 'price.day_start', 'price_days', $id, null, $record);

            return DB::table('price_days')->find($id);
        }, 3);
    }
}
