<?php

namespace Tests\Feature;

use App\Models\FarmerCrop;
use App\Models\ForecastRun;
use App\Models\Party;
use App\Models\Product;
use App\Services\ForecastSignals;
use App\Services\ForecastSources;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ForecastSignalsTest extends TestCase
{
    use RefreshDatabase;

    public function test_snapshots_are_loaded_only_for_the_requested_series_and_past_dates(): void
    {
        $product = Product::create(['name' => 'Sayur snapshot']);
        $grade = $product->grades()->create(['name' => 'A']);
        $otherGrade = $product->grades()->create(['name' => 'B']);
        $run = ForecastRun::create(['status' => 'completed', 'fingerprint' => str_repeat('a', 64), 'started_at' => now()]);
        foreach ([[$grade->id, 'buy', 30, '2026-11-27'], [$grade->id, 'sell', 30, '2026-11-27'],
            [$grade->id, 'buy', 7, '2026-11-27'], [$otherGrade->id, 'buy', 30, '2026-11-27'],
            [$grade->id, 'buy', 30, '2026-11-28'], [$grade->id, 'buy', 30, '2023-11-27']] as [$id, $side, $horizon, $date]) {
            DB::table('price_forecasts')->insert([
                'forecast_run_id' => $run->id, 'product_grade_id' => $id, 'side' => $side,
                'horizon_days' => $horizon, 'as_of' => $date, 'status' => 'insufficient',
                'details' => json_encode(['signals' => ['supply_gap' => 1]]),
            ]);
        }
        $this->assertSame(['2026-11-27' => ['supply_gap' => 1]], app(ForecastSignals::class)->snapshots('2026-11-28', $grade->id, 'buy', 30));
    }

    public function test_context_links_only_fresh_matching_weather_market_and_known_orders(): void
    {
        $this->travelTo(Carbon::parse('2026-11-28'));
        $farmer = Party::create(['type' => 'farmer', 'name' => 'Petani sinyal']);
        $product = Product::create(['name' => 'Cabai sinyal']);
        FarmerCrop::create([
            'party_id' => $farmer->id, 'product_id' => $product->id, 'name' => 'Kebun sinyal', 'location' => 'Kebun',
            'latitude' => -6.9, 'longitude' => 107.6, 'planted_on' => '2026-09-01',
            'first_harvest_on' => '2026-12-01', 'last_harvest_on' => '2026-12-28', 'condition' => 'pest',
        ]);
        DB::table('climate_forecasts')->insert([
            'location_key' => ForecastSources::locationKey(-6.9, 107.6), 'location' => 'Kebun',
            'latitude' => -6.9, 'longitude' => 107.6, 'forecast_month' => '2026-12-01',
            'rain_range' => '200-300', 'source' => 'BMKG', 'source_url' => 'https://www.bmkg.go.id', 'retrieved_at' => now(),
        ]);
        DB::table('market_prices')->insert([
            'product_id' => $product->id, 'observed_on' => '2026-11-27', 'source' => 'Pasar petani', 'region' => 'Kota',
            'level' => 'producer', 'price' => 10000,
        ]);
        DB::table('forecast_factors')->insert([
            'product_id' => $product->id, 'kind' => 'demand', 'name' => 'Pesanan',
            'starts_on' => '2026-12-01', 'ends_on' => '2026-12-03', 'quantity_kg' => 50,
        ]);
        DB::table('forecast_factors')->insert([
            'product_id' => $product->id, 'kind' => 'holiday', 'name' => 'Kalender permintaan',
            'starts_on' => '2026-12-01', 'ends_on' => '2026-12-03',
        ]);
        $service = app(ForecastSignals::class);
        $features = $service->features($product->id, 5000, 'buy', '2026-11-28', 30,
            ['incoming_kg' => 100, 'sold_kg' => 100, 'loss_kg' => 10],
            ['unknown_yield' => 0, 'expected_kg' => 200], $service->context('2026-11-28'));
        $this->assertSame(1.0, $features['supply_gap']);
        $this->assertSame(.5, $features['order_ratio']);
        $this->assertEqualsWithDelta(log(2), $features['market_gap'], .00001);
        $this->assertEqualsWithDelta(250 / 300, $features['rain_index'], .00001);
        $this->assertSame(1.0, $features['weather_available']);
        $this->assertEquals(1, $features['crop_problem_share']);
        $this->assertSame(.1, $features['loss_ratio']);
        $this->assertSame(.1, $features['calendar_share']);
        $sell = $service->features($product->id, 5000, 'sell', '2026-11-28', 30, [], null, $service->context('2026-11-28'));
        $this->assertSame(0.0, $sell['market_available']);
    }
}
