<?php

namespace Tests\Feature;

use App\Livewire\ForecastDashboard;
use App\Livewire\QuickEntry;
use App\Models\FarmerCrop;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Services\Forecasts;
use App\Services\Warehouse;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class RecordBasedForecastTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Party $farmer;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-28 10:00', 'Asia/Jakarta'));
        $this->owner = User::factory()->create(['role' => 'owner', 'active' => true]);
        $this->actingAs($this->owner);
        $this->farmer = Party::create(['type' => 'farmer', 'name' => 'Petani catatan nyata', 'active' => true]);
        $this->product = Product::create(['name' => 'Tomat catatan nyata', 'active' => true]);
        $this->product->grades()->create(['name' => 'A', 'active' => true]);
    }

    private function legacyCrop(): FarmerCrop
    {
        return FarmerCrop::create([
            'party_id' => $this->farmer->id, 'product_id' => $this->product->id,
            'name' => 'Arsip musim', 'location' => 'Lokasi lama', 'planted_on' => '2026-09-01',
            'first_harvest_on' => '2026-11-28', 'last_harvest_on' => '2026-12-28',
            'expected_kg' => '9999', 'status' => 'growing',
        ]);
    }

    public function test_purchase_does_not_require_a_season_even_when_old_crop_records_exist(): void
    {
        $this->legacyCrop();
        app(\App\Services\DailyPrices::class)->save($this->owner, '2026-11-28', [
            $this->product->grades->first()->id => ['buy' => '5000'],
        ]);
        Livewire::test(QuickEntry::class, ['type' => 'purchase'])
            ->call('chooseParty', $this->farmer->id)->call('selectProduct', $this->product->id)
            ->set('form.items.0.quantity', '10')
            ->call('save', 'final')->assertHasNoErrors();

        $this->assertDatabaseHas('document_items', ['quantity' => '10', 'harvest_number' => null]);
        $this->get(route('crops.index'))->assertOk()->assertSee('Petani catatan nyata')->assertSee('Tomat catatan nyata');
    }

    public function test_purchase_ui_uses_date_without_pick_or_season_inputs(): void
    {
        $this->legacyCrop();
        Livewire::test(QuickEntry::class, ['type' => 'purchase'])
            ->call('chooseParty', $this->farmer->id)->call('selectProduct', $this->product->id)
            ->assertDontSee('Musim tanam')->assertDontSee('Panen ke')->assertSee('Tanggal transaksi')
            ->assertDontSee('Tambah musim petani');
    }

    public function test_old_form_links_do_not_require_unknown_farm_or_market_data(): void
    {
        $this->get(route('crops.create'))->assertRedirect(route('transactions.create', 'purchase'));
        $this->get(route('forecasts.inputs'))->assertRedirect(route('forecasts'));
        $this->post(route('crops.store'), [])->assertStatus(410);
        $this->assertDatabaseCount('farmer_crops', 0);
        $this->get(route('forecasts'))->assertOk()->assertDontSee('Tanggal tanam')->assertDontSee('luas yang diisi')->assertDontSee('Acuan tambahan')->assertDontSee('Cuaca dan status sumber tambahan');
    }

    public function test_unknown_future_harvest_is_not_invented_from_old_manual_estimates(): void
    {
        $this->legacyCrop();
        $run = app(Forecasts::class)->refresh();
        $row = DB::table('price_forecasts')->where('forecast_run_id', $run->id)->first();
        $this->assertSame('insufficient', $row->status);
        $this->assertNull($row->predicted_price);
        $this->assertNull(json_decode($row->details, true)['supply'] ?? null);
    }

    public function test_forecasts_ignore_changes_to_unused_season_and_external_data(): void
    {
        $crop = $this->legacyCrop();
        $service = app(Forecasts::class);
        $before = $service->fingerprint('2026-11-28');
        $crop->update(['expected_kg' => '888888', 'location' => 'Nama lain']);
        DB::table('market_prices')->insert([
            'product_id' => $this->product->id, 'observed_on' => '2026-11-28',
            'source' => 'Data luar lama', 'region' => 'Daerah luar', 'level' => 'producer', 'price' => '9999999',
        ]);
        $this->assertSame($before, $service->fingerprint('2026-11-28'));
    }

    public function test_activity_and_supply_history_exclude_drafts_and_reversed_receipts(): void
    {
        $this->legacyCrop();
        $receipt = function (string $quantity, string $status = 'final') {
            return app(Warehouse::class)->submit($this->owner, 'purchase', [
                'operational_date' => '2026-11-28', 'idempotency_key' => (string) Str::uuid(),
                'status' => $status, 'party_id' => $this->farmer->id,
                'weights' => [['product_id' => $this->product->id, 'gross' => $quantity, 'tare' => '0']],
                'items' => [['product_grade_id' => $this->product->grades->first()->id, 'quantity' => $quantity, 'price' => '5000', 'price_reason' => 'Kesepakatan']],
            ]);
        };
        $receipt('10');
        $receipt('90', 'draft');
        $reversed = $receipt('4');
        app(Warehouse::class)->submit($this->owner, 'reversal', [
            'operational_date' => '2026-11-28', 'idempotency_key' => (string) Str::uuid(),
            'status' => 'final', 'reference_id' => $reversed->id, 'notes' => 'Salah catat',
        ]);

        $this->get(route('crops.index'))->assertOk()->assertViewHas('receipts', function ($receipts) {
            return $receipts->count() === 1 && (float) $receipts[0]->quantity === 10.0 && (int) $receipts[0]->receipt_count === 1;
        });
        Livewire::test(ForecastDashboard::class)
            ->assertViewHas('activity', function ($activity) {
                $row = $activity->first();

                return count($activity) === 1 && (float) $row['incoming_kg'] === 10.0 && (float) $row['stock_kg'] === 10.0;
            });
    }

    public function test_forecast_and_old_sync_command_make_no_network_requests(): void
    {
        Http::fake();
        $this->artisan('warehouse:forecast')->assertSuccessful();
        $this->artisan('warehouse:forecast-sources')->assertSuccessful();
        Http::assertNothingSent();
        $events = collect(app(Schedule::class)->events());
        $this->assertFalse($events->contains(fn ($event) => str_contains($event->command ?? '', 'warehouse:forecast-sources')));
    }
}
