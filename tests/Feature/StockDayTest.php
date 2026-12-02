<?php

namespace Tests\Feature;

use App\Livewire\EasyEntry;
use App\Livewire\TransactionForm;
use App\Models\Document;
use App\Models\InventoryLot;
use App\Models\Party;
use App\Models\Product;
use App\Models\ProductGrade;
use App\Models\User;
use App\Services\Closing;
use App\Services\Ledger;
use App\Services\Reports;
use App\Services\Warehouse;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class StockDayTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Party $farmer;

    private Party $customer;

    private ProductGrade $grade;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-12 12:00:00', 'Asia/Jakarta'));
        $this->owner = User::factory()->create(['role' => 'owner', 'active' => true]);
        $this->actingAs($this->owner);
        $this->farmer = Party::create(['name' => 'Petani sisa', 'type' => 'farmer', 'active' => true]);
        $this->customer = Party::create(['name' => 'Pembeli sisa', 'type' => 'customer', 'active' => true]);
        $product = Product::create(['name' => 'Tomat sisa', 'active' => true]);
        $this->grade = $product->grades()->create(['name' => 'Utama', 'active' => true]);
    }

    private function transaction(string $type, string $date, array $data): Document
    {
        return app(Warehouse::class)->submit($this->owner, $type, $data + [
            'operational_date' => $date, 'idempotency_key' => (string) Str::uuid(),
            'status' => 'final', 'notes' => 'Pemeriksaan sisa gudang',
        ]);
    }

    private function item(string $quantity, string $price): array
    {
        return ['product_grade_id' => $this->grade->id, 'quantity' => $quantity, 'price' => $price, 'price_reason' => 'Harga disepakati'];
    }

    private function purchase(string $date, string $quantity = '100', string $price = '5000'): Document
    {
        return $this->transaction('purchase', $date, [
            'party_id' => $this->farmer->id, 'items' => [$this->item($quantity, $price)],
            'weights' => [['product_id' => $this->grade->product_id, 'gross' => $quantity, 'tare' => '0']],
        ]);
    }

    private function sale(string $date, string $quantity): Document
    {
        return $this->transaction('sale', $date, ['party_id' => $this->customer->id, 'items' => [$this->item($quantity, '7000')]]);
    }

    public function test_unsold_goods_remain_inventory_after_the_day_is_closed(): void
    {
        $purchase = $this->purchase('2026-11-11');
        $this->sale('2026-11-11', '70');
        $day = app(Reports::class)->stockDay('2026-11-11');
        $row = $day['rows']->sole();

        $this->assertSame('0.000', $row->opening_quantity);
        $this->assertSame('100.000', $row->received_quantity);
        $this->assertSame('70.000', $row->sold_quantity);
        $this->assertSame('30.000', $row->remaining_quantity);
        $this->assertSame('150000.00', $row->remaining_value);
        $this->assertSame('0.00', $row->loss_value);
        $closing = app(Closing::class)->close('2026-11-11', true, $this->owner);
        $this->assertSame('150000.00', $closing->summary['inventory']);
        $this->assertSame('0.00', $closing->summary['loss']);
        $this->assertSame('30.000', InventoryLot::firstOrFail()->remaining_quantity);
        $this->assertSame('500000.00', app(Ledger::class)->outstanding($purchase));
    }

    public function test_remaining_goods_can_be_sold_later_or_lost_without_rewriting_the_first_day(): void
    {
        $this->purchase('2026-11-11');
        $this->sale('2026-11-11', '70');
        $this->sale('2026-11-12', '20');
        $this->transaction('loss', '2026-11-12', ['items' => [$this->item('10', '0')]]);

        $row = app(Reports::class)->stockDay('2026-11-12')['rows']->sole();
        $this->assertSame('30.000', $row->opening_quantity);
        $this->assertSame('0.000', $row->received_quantity);
        $this->assertSame('20.000', $row->sold_quantity);
        $this->assertSame('10.000', $row->lost_quantity);
        $this->assertSame('0.000', $row->remaining_quantity);
        $this->assertSame('0.00', $row->remaining_value);
        $this->assertSame('50000.00', $row->loss_value);
        $this->assertSame('30.000', app(Reports::class)->stockDay('2026-11-11')['rows']->sole()->remaining_quantity);
        $this->assertSame('-10000.00', app(Reports::class)->summary('2026-11-12', '2026-11-12')['net_profit']);
        $this->assertSame('-500000.00', app(Ledger::class)->balance('AP_FARMER', $this->farmer->id));
    }

    public function test_brought_forward_stock_and_fifo_cost_are_included_and_drafts_are_excluded(): void
    {
        $this->purchase('2026-11-10', '10', '4000');
        $this->purchase('2026-11-11', '20');
        $this->sale('2026-11-11', '15');
        $this->transaction('purchase', '2026-11-11', ['status' => 'draft', 'party_id' => $this->farmer->id, 'items' => [$this->item('999', '5000')]]);
        $day = app(Reports::class)->stockDay('2026-11-11');
        $row = $day['rows']->sole();

        $this->assertSame('10.000', $row->opening_quantity);
        $this->assertSame('20.000', $row->received_quantity);
        $this->assertSame('15.000', $row->sold_quantity);
        $this->assertSame('15.000', $row->remaining_quantity);
        $this->assertSame('75000.00', $row->remaining_value);
        $this->assertSame('15.000', $day['totals']['remaining_quantity']);
        $this->assertSame('75000.00', $day['totals']['remaining_value']);
        $this->assertCount(0, app(Reports::class)->stockDay('2026-11-09')['rows']);
    }

    public function test_returns_and_reversals_reconcile_on_their_actual_dates(): void
    {
        $this->purchase('2026-11-10', '10');
        $sale = $this->sale('2026-11-11', '4');
        $this->transaction('return', '2026-11-12', ['reference_id' => $sale->id, 'items' => [
            ['original_item_id' => $sale->items->sole()->id, 'quantity' => '1'],
        ]]);
        $row = app(Reports::class)->stockDay('2026-11-12')['rows']->sole();
        $this->assertSame('6.000', $row->opening_quantity);
        $this->assertSame('1.000', $row->other_quantity);
        $this->assertSame('7.000', $row->remaining_quantity);
        $this->assertSame('35000.00', $row->remaining_value);
        $this->assertSame('6.000', app(Reports::class)->stockDay('2026-11-11')['rows']->sole()->remaining_quantity);

        $loss = $this->transaction('loss', '2026-11-12', ['items' => [$this->item('2', '0')]]);
        $this->transaction('reversal', '2026-11-12', ['reference_id' => $loss->id]);
        $row = app(Reports::class)->stockDay('2026-11-12')['rows']->sole();
        $this->assertSame('0.000', $row->lost_quantity);
        $this->assertSame('0.00', $row->loss_value);
        $this->assertSame('7.000', $row->remaining_quantity);
    }

    public function test_daily_comparison_honors_grade_supplier_and_search_filters(): void
    {
        $this->purchase('2026-11-11', '10');
        $reports = app(Reports::class);
        $this->assertCount(1, $reports->stockDay('2026-11-11', $this->grade->id, $this->farmer->id, ['q' => 'Tomat'])['rows']);
        $this->assertCount(0, $reports->stockDay('2026-11-11', party: $this->customer->id)['rows']);
        $this->assertCount(0, $reports->stockDay('2026-11-11', filters: ['q' => 'Tidak ditemukan'])['rows']);
        $this->assertCount(0, $reports->stockDay('2026-11-11', filters: ['type' => 'harvest'])['rows']);
    }

    public function test_inventory_history_follows_the_selected_grade_supplier_search_and_transaction_type(): void
    {
        $purchase = $this->purchase('2026-11-12');
        $this->sale('2026-11-12', '70');
        $other = Product::create(['name' => 'Kentang lain', 'active' => true]);
        $otherGrade = $other->grades()->create(['name' => 'Utama', 'active' => true]);
        $this->transaction('purchase', '2026-11-12', ['party_id' => $this->farmer->id,
            'items' => [['product_grade_id' => $otherGrade->id, 'quantity' => '10', 'price' => '5000', 'price_reason' => 'Harga disepakati']],
            'weights' => [['product_id' => $other->id, 'gross' => '10', 'tare' => '0']],
        ]);
        $this->get(route('inventory', ['product_grade_id' => $this->grade->id, 'party_id' => $this->farmer->id,
            'q' => 'Tomat sisa', 'type' => 'purchase']))->assertOk()
            ->assertViewHas('movements', fn ($rows) => $rows->count() === 1 && $rows->first()->document_id === $purchase->id);
        $this->get(route('inventory', ['q' => 'Tidak ditemukan']))->assertOk()
            ->assertViewHas('movements', fn ($rows) => $rows->isEmpty());
    }

    public function test_empty_search_results_explain_the_filter_instead_of_claiming_the_warehouse_has_no_transactions(): void
    {
        $this->purchase('2026-11-12');
        $this->get(route('inventory', ['q' => 'Tidak ditemukan']))->assertOk()
            ->assertSee('Tidak ada stok yang sesuai filter')
            ->assertSee('Tidak ada batch yang sesuai filter')
            ->assertSee('Tidak ada riwayat yang sesuai filter')
            ->assertSee('Reset filter')->assertDontSee('Finalisasi sayur masuk dan pengiriman');
    }

    public function test_remaining_stock_stays_on_inventory_with_role_appropriate_actions(): void
    {
        $this->purchase('2026-11-12');
        $this->sale('2026-11-12', '70');
        $this->get(route('dashboard'))->assertOk()->assertDontSee('Sisa gudang hari ini');
        $this->get(route('inventory'))->assertOk()->assertSee('Perbandingan sayur harian')
            ->assertSee('Sisa awal')->assertSee('Terjual')->assertSee('Jual sisa')->assertSee('Catat rugi')
            ->assertViewHas('stockDay', fn ($day) => $day['totals']['remaining_quantity'] === '30.000');
        $worker = User::factory()->create(['role' => 'warehouse', 'active' => true]);
        $this->actingAs($worker)->get(route('inventory'))->assertOk()->assertSee('Jual sisa')->assertDontSee('aria-label="Catat rugi ', false);
        $this->actingAs($this->owner)->get(route('inventory', ['from' => '2026-11-11', 'to' => '2026-11-11']))
            ->assertOk()->assertDontSee('Jual sisa')->assertDontSee('aria-label="Catat rugi ', false);
    }

    public function test_remaining_stock_links_prefill_the_exact_grade_and_weight_without_posting(): void
    {
        $second = $this->grade->product->grades()->create(['name' => 'Kedua', 'active' => true]);
        Livewire::withQueryParams(['grade' => $second->id, 'quantity' => '3,5'])->test(TransactionForm::class, ['type' => 'loss'])
            ->assertSet('form.items.0.product_grade_id', $second->id)->assertSet('form.items.0.quantity', '3.500');
        Livewire::withQueryParams(['grade' => $second->id, 'quantity' => '3,5'])->test(EasyEntry::class, ['type' => 'sale'])
            ->assertSet('form.items.0.product_grade_id', $second->id)->assertSet('form.items.0.quantity', '3.500');
        $this->assertSame(0, Document::count());
        $this->assertSame(0, DB::table('journal_entries')->count());
    }

    public function test_prefilled_loss_requires_a_reason_and_uses_purchase_cost(): void
    {
        $purchase = $this->purchase('2026-11-12', '10');
        $wizard = Livewire::withQueryParams(['grade' => $this->grade->id, 'quantity' => '6'])
            ->test(TransactionForm::class, ['type' => 'loss'])
            ->assertSee('Modal stok dihitung otomatis')->assertDontSee('Total perkiraan')
            ->call('save', 'final')->assertHasErrors();
        $this->assertSame('10.000', InventoryLot::firstOrFail()->remaining_quantity);
        $wizard->set('form.notes', 'Sisa tidak laku dan sudah busuk')->call('save', 'final')->assertHasNoErrors();
        $this->assertSame('4.000', InventoryLot::firstOrFail()->remaining_quantity);
        $this->assertSame('30000.00', app(Ledger::class)->balance('LOSS'));
        $this->assertSame('50000.00', app(Ledger::class)->outstanding($purchase));
    }

    public function test_fractional_weights_reconcile_to_zero_without_phantom_stock(): void
    {
        $this->purchase('2026-11-11', '0.3');
        $this->sale('2026-11-11', '0.1');
        $this->transaction('loss', '2026-11-11', ['items' => [$this->item('0.2', '0')]]);
        $row = app(Reports::class)->stockDay('2026-11-11')['rows']->sole();
        $this->assertSame('0.000', $row->remaining_quantity);
        $this->assertSame('0.00', $row->remaining_value);
        $this->assertSame('1000.00', $row->loss_value);
        $this->assertCount(0, app(Reports::class)->stockDay('2026-11-12')['rows']);
    }

    public function test_inactive_grades_still_show_stock_without_offering_actions_that_would_fail(): void
    {
        $this->purchase('2026-11-12', '10');
        $this->grade->update(['active' => false]);
        $this->get(route('inventory'))->assertOk()->assertSee('Tomat sisa')
            ->assertSee('Sayur / kualitas nonaktif')->assertDontSee('Jual sisa')
            ->assertDontSee('aria-label="Catat rugi ', false);
    }
}
