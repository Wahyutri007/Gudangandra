<?php

namespace Tests\Feature;

use App\Models\Party;
use App\Models\Product;
use App\Models\ProductGrade;
use App\Models\User;
use App\Services\Forecasts;
use App\Services\Warehouse;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ForecastsTest extends TestCase
{
    use RefreshDatabase;

    public function test_refresh_is_idempotent_and_uses_only_final_real_prices(): void
    {
        $this->travelTo(Carbon::parse('2026-11-28 10:00', 'Asia/Jakarta'));
        $user = User::factory()->create(['role' => 'owner', 'active' => true]);
        $farmer = Party::create(['type' => 'farmer', 'name' => 'Petani prediksi']);
        $product = Product::create(['name' => 'Tomat']);
        $grade = ProductGrade::create(['product_id' => $product->id, 'name' => 'A']);
        app(Warehouse::class)->submit($user, 'purchase', [
            'operational_date' => '2026-11-28', 'idempotency_key' => (string) Str::uuid(), 'status' => 'final',
            'party_id' => $farmer->id,
            'weights' => [['product_id' => $product->id, 'gross' => '100', 'tare' => '0']],
            'items' => [['product_grade_id' => $grade->id, 'quantity' => '100', 'price' => '5000', 'price_reason' => 'Pasar']],
        ]);
        app(Warehouse::class)->submit($user, 'purchase', [
            'operational_date' => '2026-11-28', 'idempotency_key' => (string) Str::uuid(), 'status' => 'draft',
            'party_id' => $farmer->id, 'items' => [['product_grade_id' => $grade->id, 'quantity' => '1', 'price' => '9999999']],
        ]);
        $run = app(Forecasts::class)->refresh();
        $this->assertSame('completed', $run->status);
        $row = DB::table('price_forecasts')->where('side', 'buy')->where('horizon_days', 30)->first();
        $this->assertEquals(5000, $row->current_price);
        $this->assertSame('insufficient', $row->status);
        $this->assertNull($row->predicted_price);
        $details = json_decode($row->details, true);
        $this->assertArrayHasKey('signals', $details);
        $this->assertArrayNotHasKey('weather_available', $details['signals']);
        $this->assertEquals(100, $details['flow']['incoming_kg']);
        $this->assertSame($run->id, app(Forecasts::class)->refresh()->id);
        $this->assertSame(10, DB::table('price_forecasts')->count());
        $this->assertSame(1, DB::table('forecast_runs')->count());
    }

    public function test_command_is_scheduled_and_never_requires_an_open_browser(): void
    {
        $this->artisan('warehouse:forecast')->assertSuccessful();
        $events = collect(app(Schedule::class)->events());
        $event = $events->first(fn ($event) => str_contains($event->command ?? '', 'warehouse:forecast'));
        $this->assertNotNull($event);
        $this->assertSame('*/5 * * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
    }
}
