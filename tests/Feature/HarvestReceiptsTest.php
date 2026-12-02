<?php

namespace Tests\Feature;

use App\Livewire\QuickEntry;
use App\Models\Document;
use App\Models\FarmerCrop;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Services\FarmerCrops;
use App\Services\Forecasts;
use App\Services\ForecastSignals;
use App\Services\Ledger;
use App\Services\Warehouse;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class HarvestReceiptsTest extends TestCase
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
        $this->farmer = Party::create(['name' => 'Petani panen nyata', 'type' => 'farmer', 'active' => true]);
        $this->product = Product::create(['name' => 'Cabai panen nyata', 'active' => true]);
        $this->product->grades()->create(['name' => 'A', 'active' => true]);
    }

    private function input(array $changes = []): array
    {
        return array_replace([
            'operational_date' => '2026-11-28', 'idempotency_key' => (string) Str::uuid(),
            'party_id' => $this->farmer->id, 'status' => 'final',
            'weights' => [['product_id' => $this->product->id, 'gross' => '100', 'tare' => '0']],
            'items' => [['product_grade_id' => $this->product->grades->first()->id, 'quantity' => '100',
                'price' => '5000', 'price_reason' => 'Kesepakatan hasil panen']],
        ], $changes);
    }

    private function receive(array $changes = []): Document
    {
        return app(Warehouse::class)->submit($this->owner, 'purchase', $this->input($changes));
    }

    public function test_receipts_open_one_harvest_series_without_planting_metadata_and_keep_money_balanced(): void
    {
        $first = $this->receive();
        $second = $this->receive();
        $crop = FarmerCrop::findOrFail($first->items->first()->farmer_crop_id);
        $this->assertSame($crop->id, $second->items->first()->farmer_crop_id);
        $this->assertSame(1, $first->items->first()->harvest_number);
        $this->assertSame(2, $second->items->first()->harvest_number);
        $this->assertNull($crop->planted_on);
        $this->assertNull($crop->last_harvest_on);
        $this->assertNull($crop->expected_kg);
        $summary = app(FarmerCrops::class)->summary($crop);
        $this->assertCount(2, $summary['picks']);
        $this->assertSame('200.000', $summary['quantity']);
        $this->assertSame('1000000.00', $summary['value']);
        $this->assertSame('-1000000.00', app(Ledger::class)->balance('AP_FARMER', $this->farmer->id));
        $this->get(route('documents.print', ['document' => $second->id, 'width' => '58']))->assertOk()
            ->assertSee('28/11/2026')->assertDontSee('Panen ke-2');
    }

    public function test_receipt_summary_groups_deliveries_by_transaction_date(): void
    {
        $first = $this->receive();
        $this->receive();
        $this->travelTo(Carbon::parse('2026-11-29 10:00', 'Asia/Jakarta'));
        $this->receive(['operational_date' => '2026-11-29']);

        $summary = app(FarmerCrops::class)->summary($first->items->first()->farmerCrop);

        $this->assertCount(2, $summary['days']);
        $this->assertSame('2026-11-28', $summary['days'][0]->operational_date);
        $this->assertEquals(200, $summary['days'][0]->quantity);
        $this->assertEquals(1000000, $summary['days'][0]->value);
        $this->assertSame(2, (int) $summary['days'][0]->receipt_count);
        $this->assertSame('2026-11-29', $summary['days'][1]->operational_date);
        $this->assertEquals(100, $summary['days'][1]->quantity);
    }

    public function test_same_pick_on_multiple_grades_and_deliveries_is_counted_once(): void
    {
        $grade = $this->product->grades()->create(['name' => 'B', 'active' => true]);
        $row = $this->input()['items'][0] + ['harvest_number' => 1];
        $first = $this->receive(['items' => [array_replace($row, ['quantity' => '60']),
            array_replace($row, ['product_grade_id' => $grade->id, 'quantity' => '40'])]]);
        $this->receive(['items' => [$row]]);
        $this->assertSame($first->items[0]->farmer_crop_id, $first->items[1]->farmer_crop_id);
        $summary = app(FarmerCrops::class)->summary($first->items[0]->farmerCrop);
        $this->assertCount(1, $summary['picks']);
        $this->assertSame('200.000', $summary['quantity']);
    }

    public function test_finishing_keeps_accounting_and_next_receipt_starts_at_one(): void
    {
        $first = $this->receive();
        $crop = $first->items->first()->farmerCrop;
        $this->post(route('crops.finish', $crop), ['finished_on' => '2026-11-28'])->assertRedirect(route('crops.show', $crop));
        $this->assertSame('finished', $crop->fresh()->status);
        $this->assertSame('-500000.00', app(Ledger::class)->balance('AP_FARMER', $this->farmer->id));
        $next = $this->receive()->items->first();
        $this->assertNotSame($crop->id, $next->farmer_crop_id);
        $this->assertSame(1, $next->harvest_number);
        $this->get(route('crops.show', $crop))->assertOk()->assertSee('Hasil per tanggal')
            ->assertSee('Panen selesai')->assertDontSee('Panen ke-1')->assertDontSee('Tanggal tanam');
    }

    public function test_drafts_do_not_open_series_and_reversal_removes_active_yield(): void
    {
        $draft = $this->receive(['status' => 'draft']);
        $this->assertDatabaseCount('farmer_crops', 0);
        $final = $this->receive();
        $crop = $final->items->first()->farmerCrop;
        app(Warehouse::class)->submit($this->owner, 'reversal', [
            'operational_date' => '2026-11-28', 'idempotency_key' => (string) Str::uuid(),
            'status' => 'final', 'reference_id' => $final->id, 'notes' => 'Koreksi panen',
        ]);
        $this->assertSame('0.000', app(FarmerCrops::class)->summary($crop)['quantity']);
        $this->assertSame(1, app(FarmerCrops::class)->nextHarvest($crop->id));
        $this->assertSame('draft', $draft->fresh()->status);
    }

    public function test_invalid_pick_rolls_back_series_and_document(): void
    {
        $input = $this->input();
        $input['items'][0]['harvest_number'] = '';
        try {
            app(Warehouse::class)->submit($this->owner, 'purchase', $input);
            $this->fail('Empty harvest number accepted.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('form.items.0.harvest_number', $error->errors());
        }
        $this->assertDatabaseCount('documents', 0);
        $this->assertDatabaseCount('farmer_crops', 0);
    }

    public function test_new_form_uses_dates_even_when_a_numbered_harvest_exists(): void
    {
        $this->receive();
        $other = Party::create(['name' => 'Petani baru', 'type' => 'farmer', 'active' => true]);
        Livewire::test(QuickEntry::class, ['type' => 'purchase'])
            ->call('chooseParty', $this->farmer->id)->call('selectProduct', $this->product->id)
            ->assertDontSee('Panen ke')->assertDontSee('Musim tanam')->assertDontSee('Tanggal tanam')
            ->assertSet('form.items.0.harvest_number', null)
            ->call('chooseParty', $other->id)->assertSet('form.items.0.harvest_number', null)
            ->assertSet('form.items.0.farmer_crop_id', '');
    }

    public function test_cashier_cannot_finish_and_failed_purchase_does_not_leave_a_series(): void
    {
        $first = $this->receive();
        $cashier = User::factory()->create(['role' => 'cashier', 'active' => true]);
        $this->actingAs($cashier)->post(route('crops.finish', $first->items->first()->farmerCrop), ['finished_on' => '2026-11-28'])->assertForbidden();
        $this->assertSame('harvesting', $first->items->first()->farmerCrop->status);
        $this->actingAs($this->owner);
        $other = Party::create(['name' => 'Petani salah timbang', 'type' => 'farmer', 'active' => true]);
        try {
            $this->receive(['party_id' => $other->id, 'weights' => []]);
            $this->fail('Invalid weighing accepted.');
        } catch (ValidationException $error) {
            $this->assertDatabaseCount('farmer_crops', 1);
        }
    }

    public function test_actual_pick_progress_is_available_as_a_forecast_signal_without_a_season_plan(): void
    {
        $this->receive();
        $row = $this->input()['items'][0];
        $this->receive(['weights' => [['product_id' => $this->product->id, 'gross' => '50', 'tare' => '0']],
            'items' => [array_replace($row, ['quantity' => '50', 'harvest_number' => 2])]]);
        $progress = app(FarmerCrops::class)->progress('2026-11-28')[$this->product->id];
        $this->assertSame(1, $progress['active_count']);
        $this->assertSame(1, $progress['farmer_count']);
        $this->assertSame(2.0, $progress['mean_pick']);
        $this->assertSame(50.0, $progress['last_pick_kg']);
        $this->assertSame(-50.0, $progress['pick_change_pct']);
        $service = app(ForecastSignals::class);
        $features = $service->features($this->product->id, 5000, 'buy', '2026-11-28', 30, [], null, $service->context('2026-11-28'));
        $this->assertSame(-.5, $features['pick_yield_change']);
        $this->assertSame(2.0, $features['harvest_stage']);
        app(Forecasts::class)->refresh();
        $snapshot = json_decode(DB::table('price_forecasts')->where('side', 'buy')->where('horizon_days', 30)->value('details'), true);
        $this->assertSame(-.5, $snapshot['signals']['pick_yield_change']);
        $this->assertArrayNotHasKey('supply', $snapshot);
    }
}
