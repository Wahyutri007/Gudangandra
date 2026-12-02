<?php

namespace Tests\Feature;

use App\Models\FarmerCrop;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Services\ForecastInputs;
use App\Services\ForecastSignals;
use App\Services\ForecastSources;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ForecastSourcesTest extends TestCase
{
    use RefreshDatabase;

    public function test_optional_product_location_supplies_weather_without_a_planting_record(): void
    {
        $this->travelTo(Carbon::parse('2026-11-28'));
        $owner = User::factory()->create(['role' => 'owner', 'active' => true]);
        $product = Product::create(['name' => 'Cabai lokasi umum']);
        app(ForecastInputs::class)->weatherLocation($owner, ['product_id' => $product->id,
            'location' => 'Bandung', 'latitude' => -6.9, 'longitude' => 107.6]);
        Http::preventStrayRequests();
        Http::fake([
            '*MapServer?*' => Http::response(['layers' => [['id' => 9, 'name' => 'Prediksi Curah Hujan Bulan Desember 2026']]]),
            '*MapServer/9/query*' => Http::response(['features' => [['attributes' => ['CurahHujan' => '200-300', 'Periode' => 'Desember 2026']]]]),
            '*datanonkom*' => Http::response('<table class="panel-table"><thead><tr><th>Komoditas</th></tr></thead><tbody></tbody></table>'),
        ]);
        $this->assertSame(1, app(ForecastSources::class)->sync()['weather']);
        $service = app(ForecastSignals::class);
        $features = $service->features($product->id, 5000, 'buy', '2026-11-28', 30, [], null, $service->context('2026-11-28'));
        $this->assertSame(1.0, $features['weather_available']);
        $this->assertEqualsWithDelta(250 / 300, $features['rain_index'], .00001);
        $this->assertDatabaseCount('farmer_crops', 0);
    }

    public function test_monthly_weather_uses_published_layer_month_and_location(): void
    {
        $this->travelTo(Carbon::parse('2026-11-28'));
        $farmer = Party::create(['type' => 'farmer', 'name' => 'Petani iklim']);
        $product = Product::create(['name' => 'Tomat']);
        FarmerCrop::create([
            'party_id' => $farmer->id, 'product_id' => $product->id, 'name' => 'Kebun',
            'location' => 'Bandung', 'latitude' => -6.9, 'longitude' => 107.6,
            'planted_on' => '2026-09-01', 'first_harvest_on' => '2026-12-01', 'last_harvest_on' => '2027-02-01',
        ]);
        Http::preventStrayRequests();
        Http::fake([
            '*MapServer?*' => Http::response(['layers' => [
                ['id' => 9, 'name' => 'Prediksi Curah Hujan Bulan Januari 2027'],
            ]]),
            '*MapServer/9/query*' => Http::response(['features' => [['attributes' => ['CurahHujan' => '200-300', 'Kategori' => 'Menengah', 'Periode' => 'Januari 2027']]]]),
            '*datanonkom*' => Http::response('<table class="panel-table"><thead><tr><th>Komoditas</th></tr></thead><tbody></tbody></table>'),
        ]);
        $result = app(ForecastSources::class)->sync();
        $this->assertSame(1, $result['weather']);
        $this->assertDatabaseHas('climate_forecasts', ['forecast_month' => '2027-01-01', 'rain_range' => '200-300']);
        app(ForecastSources::class)->sync();
        $this->assertSame(1, DB::table('climate_forecasts')->count());
    }

    public function test_unavailable_sources_preserve_existing_data_and_report_failure(): void
    {
        Http::fake(['*' => Http::response([], 503)]);
        $result = app(ForecastSources::class)->sync();
        $this->assertNotEmpty($result['errors']);
        $this->assertSame(0, $result['market']);
    }

    public function test_market_parser_uses_explicit_mapping_and_observation_dates_not_scrape_date(): void
    {
        $this->travelTo(Carbon::parse('2026-11-28'));
        $product = Product::create(['name' => 'Cabai merah', 'market_commodity' => 'Cabai Merah Besar']);
        Http::fake([
            '*MapServer*' => Http::response(['layers' => []]),
            '*datanonkom*' => Http::response('<table class="panel-table"><thead><tr><th>Komoditas</th><th>26-11-2026</th><th>27-11-2026</th><th>Rerata</th></tr></thead><tbody><tr><td>Cabai Merah Besar</td><td>28.167</td><td>-</td><td>28.167</td></tr></tbody></table>'),
        ]);
        $result = app(ForecastSources::class)->sync();
        $this->assertSame(1, $result['market']);
        $this->assertDatabaseHas('market_prices', ['product_id' => $product->id, 'observed_on' => '2026-11-26', 'price' => 28167, 'level' => 'producer']);
        $this->assertSame(1, DB::table('market_prices')->count());
    }
}
