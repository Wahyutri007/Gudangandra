<?php

namespace App\Services;

use App\Models\FarmerCrop;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class ForecastSignals
{
    public function records(string $asOf): array
    {
        return ['harvests' => app(FarmerCrops::class)->progress($asOf)];
    }

    public function recordFeatures(int $product, array $flow, array $context): array
    {
        $harvest = $context['harvests'][$product] ?? [];

        return [
            'harvest_stage' => (float) ($harvest['mean_pick'] ?? 0),
            'active_harvests' => log(1 + ($harvest['active_count'] ?? 0)),
            'completed_harvests' => log(1 + ($harvest['completed_count'] ?? 0)),
            'pick_yield_available' => ($harvest['pick_change_pct'] ?? null) !== null ? 1.0 : 0.0,
            'pick_yield_change' => (float) ($harvest['pick_change_pct'] ?? 0) / 100,
            'loss_ratio' => ($flow['incoming_kg'] ?? 0) > 0 ? (float) ($flow['loss_kg'] ?? 0) / $flow['incoming_kg'] : 0.0,
            'recent_supply_change' => (float) ($flow['supply_change_pct'] ?? 0) / 100,
        ];
    }

    public function context(string $asOf): array
    {
        return [
            'harvests' => app(FarmerCrops::class)->progress($asOf),
            'weather_points' => json_decode(DB::table('settings')->where('key', 'forecast_weather_locations')->value('value') ?? '[]', true),
            'crops' => FarmerCrop::whereIn('status', FarmerCrops::ACTIVE)->get()->groupBy('product_id'),
            'weather' => DB::table('climate_forecasts')->where('retrieved_at', '>=', Carbon::parse($asOf)->subDays(7))
                ->where('forecast_month', '>=', Carbon::parse($asOf)->startOfMonth()->toDateString())->get(),
            'markets' => DB::table('market_prices')->whereBetween('observed_on', [Carbon::parse($asOf)->subDays(7)->toDateString(), $asOf])
                ->orderByDesc('observed_on')->orderByDesc('id')->get()->groupBy('product_id'),
            'factors' => DB::table('forecast_factors')->where('ends_on', '>=', $asOf)->get(),
        ];
    }

    public function features(int $product, float $price, string $side, string $asOf, int $horizon, array $flow, ?array $supply, array $context): array
    {
        $end = Carbon::parse($asOf)->addDays($horizon);
        $incoming = (float) ($flow['incoming_kg'] ?? 0) * $horizon / 30;
        $sales = (float) ($flow['sold_kg'] ?? 0) * $horizon / 30;
        $crops = $context['crops']->get($product, collect())->filter(fn ($crop) => $crop->first_harvest_on->toDateString() <= $end->toDateString());
        $locations = $crops->filter(fn ($crop) => $crop->latitude !== null && $crop->longitude !== null)
            ->map(fn ($crop) => ForecastSources::locationKey($crop->latitude, $crop->longitude))->unique()->all();
        if ($point = $context['weather_points'][$product] ?? null) {
            $locations[] = ForecastSources::locationKey($point['latitude'], $point['longitude']);
            $locations = array_unique($locations);
        }
        $rainTotal = $rainDays = 0;
        foreach ($context['weather']->whereIn('location_key', $locations) as $weather) {
            $start = Carbon::parse($weather->forecast_month);
            $stop = $start->copy()->endOfMonth();
            if ($start->gt($end) || $stop->lt(Carbon::parse($asOf))) {
                continue;
            }
            preg_match_all('/\d+(?:[.,]\d+)?/', $weather->rain_range, $numbers);
            $values = array_map(fn ($value) => (float) str_replace(',', '.', $value), $numbers[0]);
            if (! $values) {
                continue;
            }
            $days = (int) $start->max(Carbon::parse($asOf))->diffInDays($stop->min($end)) + 1;
            $rainTotal += array_sum($values) / count($values) * $days;
            $rainDays += $days;
        }
        $level = $side === 'buy' ? 'producer' : 'wholesale';
        $market = $context['markets']->get($product, collect())->firstWhere('level', $level);
        $factors = $context['factors']->filter(fn ($factor) => (! $factor->product_id || (int) $factor->product_id === $product) && $factor->starts_on <= $end->toDateString());
        $orders = 0.0;
        foreach ($factors->whereIn('kind', ['demand', 'unmet_demand']) as $factor) {
            $start = Carbon::parse($factor->starts_on);
            $stop = Carbon::parse($factor->ends_on);
            $totalDays = (int) $start->diffInDays($stop) + 1;
            $overlap = (int) $start->max(Carbon::parse($asOf))->diffInDays($stop->min($end)) + 1;
            $orders += (float) $factor->quantity_kg * $overlap / $totalDays;
        }
        $transport = $factors->where('kind', 'logistics')->sortByDesc('id')->first()?->cost_per_kg;
        $calendarDays = [];
        foreach ($factors->where('kind', 'holiday') as $factor) {
            $day = Carbon::parse($factor->starts_on)->max(Carbon::parse($asOf)->addDay());
            $last = Carbon::parse($factor->ends_on)->min($end);
            for (; $day->lte($last); $day->addDay()) {
                $calendarDays[$day->toDateString()] = true;
            }
        }

        $harvest = $context['harvests'][$product] ?? [];

        return [
            'harvest_stage' => (float) ($harvest['mean_pick'] ?? 0),
            'active_harvests' => log(1 + ($harvest['active_count'] ?? 0)),
            'completed_harvests' => log(1 + ($harvest['completed_count'] ?? 0)),
            'pick_yield_available' => ($harvest['pick_change_pct'] ?? null) !== null ? 1.0 : 0.0,
            'pick_yield_change' => (float) ($harvest['pick_change_pct'] ?? 0) / 100,
            'supply_available' => $supply && ! $supply['unknown_yield'] && $incoming > 0 ? 1.0 : 0.0,
            'supply_gap' => $supply && ! $supply['unknown_yield'] && $incoming > 0 ? $supply['expected_kg'] / $incoming - 1 : 0.0,
            'order_ratio' => $sales > 0 ? $orders / $sales : 0.0,
            'market_available' => $market && $price > 0 ? 1.0 : 0.0,
            'market_gap' => $market && $price > 0 ? log((float) $market->price / $price) : 0.0,
            'weather_available' => $rainDays > 0 ? 1.0 : 0.0,
            'rain_index' => $rainDays > 0 ? $rainTotal / $rainDays / 300 : 0.0,
            'crop_problem_share' => $crops->count() ? $crops->where('condition', '!=', 'healthy')->count() / $crops->count() : 0.0,
            'transport_ratio' => $price > 0 ? (float) $transport / $price : 0.0,
            'loss_ratio' => ($flow['incoming_kg'] ?? 0) > 0 ? (float) ($flow['loss_kg'] ?? 0) / $flow['incoming_kg'] : 0.0,
            'recent_supply_change' => (float) ($flow['supply_change_pct'] ?? 0) / 100,
            'calendar_share' => count($calendarDays) / $horizon,
        ];
    }

    public function snapshots(string $asOf, int $grade, string $side, int $horizon): array
    {
        $result = [];
        foreach (DB::table('price_forecasts')->where('as_of', '<', $asOf)
            ->where('product_grade_id', $grade)->where('side', $side)->where('horizon_days', $horizon)
            ->where('as_of', '>=', Carbon::parse($asOf)->subYears(3)->toDateString())
            ->select('as_of', 'details')->cursor() as $row) {
            $details = json_decode($row->details, true);
            if (isset($details['signals'])) {
                $result[$row->as_of] = $details['signals'];
            }
        }

        return $result;
    }
}
