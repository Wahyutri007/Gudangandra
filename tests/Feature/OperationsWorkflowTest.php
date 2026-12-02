<?php

namespace Tests\Feature;

use App\Livewire\EasyEntry;
use App\Models\Document;
use App\Models\InventoryLot;
use App\Models\Party;
use App\Models\Product;
use App\Models\ProductGrade;
use App\Models\User;
use App\Services\Collections;
use App\Services\Ledger;
use App\Services\Reports;
use App\Services\Warehouse;
use App\Support\Decimal;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class OperationsWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Party $farmer;

    private Party $customer;

    private ProductGrade $grade;

    private int $cash;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-28 12:00:00', 'Asia/Jakarta'));
        $this->owner = User::factory()->create(['role' => 'owner', 'active' => true]);
        $this->actingAs($this->owner);
        $this->farmer = Party::create(['name' => 'Petani rincian', 'type' => 'farmer', 'active' => true]);
        $this->customer = Party::create(['name' => 'Toke potongan', 'type' => 'customer', 'active' => true]);
        $product = Product::create(['name' => 'Sayur operasional', 'active' => true]);
        $this->grade = $product->grades()->create(['name' => 'Utama', 'active' => true]);
        $this->cash = DB::table('cash_accounts')->where('active', true)->value('id');
    }

    private function tx(string $type, array $data = []): Document
    {
        return app(Warehouse::class)->submit($this->owner, $type, $data + [
            'operational_date' => '2026-11-27', 'idempotency_key' => (string) Str::uuid(),
            'status' => 'final', 'cash_account_id' => $this->cash,
        ]);
    }

    private function item(string $quantity, string $price, ?ProductGrade $grade = null): array
    {
        return ['product_grade_id' => ($grade ?? $this->grade)->id, 'quantity' => $quantity, 'price' => $price, 'price_reason' => 'Harga kesepakatan'];
    }

    private function sale(): Document
    {
        $this->tx('purchase', ['party_id' => $this->farmer->id, 'items' => [$this->item('100', '5')], 'weights' => [['product_id' => $this->grade->product_id, 'gross' => '100', 'tare' => '0']]]);

        return $this->tx('sale', ['party_id' => $this->customer->id, 'items' => [$this->item('100', '10')]]);
    }

    public function test_discount_after_installment_reduces_receivable_and_revenue_only_by_the_agreed_amount(): void
    {
        $sale = $this->sale();
        $this->tx('customer_receipt', ['party_id' => $this->customer->id, 'amount' => '300']);
        $receipt = $this->tx('customer_receipt', ['party_id' => $this->customer->id, 'amount' => '500', 'deduction' => '200', 'notes' => 'Barang banyak belum terjual']);
        $ledger = app(Ledger::class);
        $this->assertSame('0.00', $ledger->outstanding($sale->fresh()));
        $this->assertSame('800.00', $ledger->balance('CASH'));
        $this->assertSame('-800.00', $ledger->balance('REVENUE'));
        $this->assertSame('-500.00', $ledger->balance('AP_FARMER', $this->farmer->id));
        $this->assertSame('200.00', $receipt->deduction);
        $this->assertSame('500.00', $receipt->total);
        $this->assertSame('0.000', InventoryLot::first()->remaining_quantity);
        $this->assertDatabaseHas('payment_allocations', ['payment_id' => $receipt->id, 'invoice_id' => $sale->id, 'amount' => '700']);
        $this->get(route('documents.show', $receipt))->assertOk()->assertSee('Potongan toke')->assertSee('Barang banyak belum terjual')->assertSee($sale->number);
        $this->get(route('documents.print', $receipt))->assertOk()->assertSee('Potongan toke')->assertSee('700,00');
    }

    public function test_partial_payment_with_discount_can_be_followed_by_another_payment(): void
    {
        $sale = $this->sale();
        $this->tx('customer_receipt', ['party_id' => $this->customer->id, 'amount' => '300', 'deduction' => '200']);
        $this->assertSame('500.00', app(Ledger::class)->outstanding($sale->fresh()));
        $this->tx('customer_receipt', ['party_id' => $this->customer->id, 'amount' => '500']);
        $this->assertSame('0.00', app(Ledger::class)->outstanding($sale->fresh()));
    }

    public function test_full_discount_can_settle_without_a_cash_account_and_reversal_restores_the_invoice(): void
    {
        $sale = $this->sale();
        $receipt = $this->tx('customer_receipt', ['party_id' => $this->customer->id, 'amount' => '0', 'deduction' => '1000', 'cash_account_id' => null]);
        $this->assertSame('0.00', app(Ledger::class)->outstanding($sale->fresh()));
        $this->assertSame('0.00', app(Ledger::class)->balance('CASH'));
        $this->tx('reversal', ['reference_id' => $receipt->id, 'operational_date' => '2026-11-28', 'notes' => 'Kesepakatan potongan dibatalkan']);
        $this->assertSame('1000.00', app(Ledger::class)->outstanding($sale->fresh()));
        $historical = app(Collections::class)->invoices('customer', $this->customer->id, '2026-11-27')->get();
        $this->assertCount(0, $historical);
        $this->assertSame('-1000.00', app(Ledger::class)->balance('REVENUE'));
    }

    public function test_cash_plus_discount_cannot_exceed_the_remaining_invoice(): void
    {
        $this->sale();
        try {
            $this->tx('customer_receipt', ['party_id' => $this->customer->id, 'amount' => '900', 'deduction' => '200']);
            $this->fail('Pembayaran dan potongan berlebih diterima.');
        } catch (ValidationException $exception) {
            $this->assertDatabaseMissing('documents', ['type' => 'customer_receipt']);
            $this->assertSame('0.00', app(Ledger::class)->balance('CASH'));
        }
    }

    public function test_discount_is_allocated_to_the_original_grades_with_exact_cents(): void
    {
        $second = $this->grade->product->grades()->create(['name' => 'Kedua', 'active' => true]);
        $this->tx('purchase', ['party_id' => $this->farmer->id, 'items' => [$this->item('1', '1'), $this->item('1', '1', $second)], 'weights' => [['product_id' => $this->grade->product_id, 'gross' => '2', 'tare' => '0']]]);
        $this->tx('sale', ['party_id' => $this->customer->id, 'items' => [$this->item('1', '1'), $this->item('1', '2', $second)]]);
        $this->tx('customer_receipt', ['party_id' => $this->customer->id, 'amount' => '2', 'deduction' => '1']);
        $this->assertSame('-0.67', app(Ledger::class)->balance('REVENUE', grade: $this->grade->id));
        $this->assertSame('-1.33', app(Ledger::class)->balance('REVENUE', grade: $second->id));
    }

    public function test_easy_receipt_review_and_full_amount_include_discount(): void
    {
        $this->sale();
        Livewire::test(EasyEntry::class, ['type' => 'customer_receipt'])
            ->call('chooseParty', $this->customer->id)->set('form.deduction', '200')->call('payFull')
            ->assertSet('form.amount', '800.00')->call('goToStep', 3)->assertHasNoErrors()
            ->assertSee('Potongan toke')->assertSee('1.000,00')->call('save', 'final')->assertHasNoErrors();
        $this->assertSame('0.00', app(Ledger::class)->balance('AR_CUSTOMER'));
    }

    public function test_owner_can_add_reusable_expense_needs_from_the_expense_form(): void
    {
        $this->tx('opening', ['account_code' => 'CASH', 'amount' => '10000']);
        $component = Livewire::test(EasyEntry::class, ['type' => 'expense'])->set('newCategory', 'Beli goni dan peti')->call('createCategory')->assertHasNoErrors();
        $category = DB::table('categories')->where('type', 'expense')->where('name', 'Beli goni dan peti')->first();
        $this->assertNotNull($category);
        $component->assertSet('form.category_id', $category->id)->set('form.amount', '500')->set('form.notes', 'Goni 10 lembar')->call('save', 'final')->assertHasNoErrors();
        $this->assertSame('500.00', app(Ledger::class)->balance('OPEX'));
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'categories', 'entity_id' => $category->id]);
        $expense = Document::where('type', 'expense')->firstOrFail();
        $this->get(route('documents.show', $expense))->assertOk()->assertSee('Beli goni dan peti');
        $this->get(route('transactions.index', 'expense'))->assertOk()->assertSee('Beli goni dan peti');
    }

    public function test_expense_quick_add_reuses_existing_name_and_legacy_finance_has_admin_access(): void
    {
        $id = DB::table('categories')->insertGetId(['type' => 'expense', 'name' => 'Goni', 'active' => true]);
        Livewire::test(EasyEntry::class, ['type' => 'expense'])->set('newCategory', ' goni ')->call('createCategory')->assertSet('form.category_id', $id);
        $this->assertSame(1, DB::table('categories')->where('type', 'expense')->whereRaw('LOWER(name) = ?', ['goni'])->count());
        $this->actingAs(User::factory()->create(['role' => 'finance', 'active' => true]));
        Livewire::test(EasyEntry::class, ['type' => 'expense'])->set('newCategory', 'Peti baru')->call('createCategory')->assertHasNoErrors();
        $this->assertDatabaseHas('categories', ['type' => 'expense', 'name' => 'Peti baru']);
    }

    public function test_farmer_list_separates_payable_from_farmer_debt_and_details_explain_sources(): void
    {
        $this->tx('opening', ['account_code' => 'CASH', 'amount' => '10000']);
        $purchase = $this->tx('purchase', ['party_id' => $this->farmer->id, 'items' => [$this->item('10', '500')], 'weights' => [['product_id' => $this->grade->product_id, 'gross' => '10', 'tare' => '0']]]);
        $advance = $this->tx('advance', ['party_id' => $this->farmer->id, 'amount' => '1200', 'notes' => 'Beli pupuk kebun cabai']);
        $this->tx('advance', ['party_id' => $this->farmer->id, 'amount' => '300', 'notes' => null]);
        $this->get(route('master.index', ['kind' => 'farmers', 'q' => $this->farmer->name]))->assertOk()
            ->assertSee('Harus dibayar ke petani')->assertSee('Utang petani ke gudang')->assertSee('5.000,00')->assertSee('1.500,00')->assertSee('Lihat rincian');
        $this->get(route('parties.show', $this->farmer))->assertOk()->assertSee('Beli pupuk kebun cabai')
            ->assertSee($purchase->number)->assertSee($advance->number)->assertSee('Keperluan tidak diisi')->assertSee('5.000,00')->assertSee('1.500,00');
        $this->get(route('master.index', ['kind' => 'farmers', 'q' => 'Nama tidak cocok']))->assertDontSee('Petani rincian');
    }

    public function test_fertilizer_purpose_is_optional_and_still_creates_clear_farmer_debt(): void
    {
        $vendor = Party::create(['name' => 'Toko uji', 'type' => 'vendor', 'active' => true]);
        $this->tx('fertilizer', ['party_id' => $this->farmer->id, 'related_party_id' => $vendor->id, 'amount' => '500', 'notes' => null]);
        $this->assertSame('500.00', app(Ledger::class)->balance('AR_FARMER', $this->farmer->id));
    }

    public function test_navigation_groups_operations_and_master_tabs_without_exposing_owner_actions_to_workers(): void
    {
        $this->get(route('master.index', 'farmers'))->assertOk()->assertSee('class="nav-group"', false)
            ->assertSee('Pencatatan')->assertSee('Pembayaran')->assertSee('Biaya gudang')
            ->assertSee('aria-label="Data petani"', false)->assertDontSee('aria-label="Jenis master"', false);
        $this->actingAs(User::factory()->create(['role' => 'warehouse', 'active' => true]));
        $this->get(route('dashboard'))->assertOk()->assertDontSee(route('transactions.index', 'payroll'))->assertDontSee(route('master.index', 'users'));
    }

    public function test_discount_uses_grade_values_after_existing_returns(): void
    {
        $second = $this->grade->product->grades()->create(['name' => 'Retur', 'active' => true]);
        $this->tx('purchase', ['party_id' => $this->farmer->id, 'items' => [$this->item('1', '5'), $this->item('1', '5', $second)], 'weights' => [['product_id' => $this->grade->product_id, 'gross' => '2', 'tare' => '0']]]);
        $sale = $this->tx('sale', ['party_id' => $this->customer->id, 'items' => [$this->item('1', '100'), $this->item('1', '100', $second)]]);
        $this->tx('return', ['reference_id' => $sale->id, 'notes' => 'Grade pertama dikembalikan', 'items' => [['original_item_id' => $sale->items->first()->id, 'quantity' => '1']]]);
        $this->tx('customer_receipt', ['party_id' => $this->customer->id, 'amount' => '80', 'deduction' => '20']);
        $this->assertSame('0.00', app(Ledger::class)->balance('REVENUE', grade: $this->grade->id));
        $this->assertSame('-80.00', app(Ledger::class)->balance('REVENUE', grade: $second->id));
    }

    public function test_return_after_negotiated_discount_requires_correction_to_prevent_excess_refund(): void
    {
        $sale = $this->sale();
        $this->tx('customer_receipt', ['party_id' => $this->customer->id, 'amount' => '800', 'deduction' => '200']);
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Koreksi pembayaran berpotongan terlebih dahulu');
        $this->tx('return', ['reference_id' => $sale->id, 'notes' => 'Retur barang', 'items' => [['original_item_id' => $sale->items->first()->id, 'quantity' => '10']]]);
    }

    public function test_discount_across_opening_balance_and_sale_is_idempotent_and_historical(): void
    {
        $opening = $this->tx('opening', ['account_code' => 'AR_CUSTOMER', 'party_id' => $this->customer->id, 'amount' => '100']);
        $sale = $this->sale();
        $payload = ['party_id' => $this->customer->id, 'amount' => '900', 'deduction' => '200', 'operational_date' => '2026-11-28', 'idempotency_key' => (string) Str::uuid()];
        $receipt = $this->tx('customer_receipt', $payload);
        $this->assertSame($receipt->id, $this->tx('customer_receipt', $payload)->id);
        $this->assertSame('0.00', app(Ledger::class)->outstanding($opening->fresh()));
        $this->assertSame('0.00', app(Ledger::class)->outstanding($sale->fresh()));
        $this->assertSame('900.00', app(Ledger::class)->balance('CASH'));
        $collections = app(Collections::class);
        $past = $collections->invoices('customer', $this->customer->id, '2026-11-27')->get();
        $this->assertSame('1100.00', Decimal::sum($past->map(fn ($invoice) => $collections->due($invoice))));
        $this->get(route('parties.show', ['party' => $this->customer->id, 'from' => '2026-11-27', 'to' => '2026-11-27']))->assertOk()->assertSee('1.100,00');
    }

    public function test_farm_revenue_reflects_discount_and_its_later_reversal(): void
    {
        $this->tx('opening', ['account_code' => 'CASH', 'amount' => '10000']);
        $farm = DB::table('farms')->insertGetId(['name' => 'Ladang potongan']);
        $cycle = DB::table('crop_cycles')->insertGetId(['farm_id' => $farm, 'name' => 'Tomat', 'started_on' => '2026-11-01']);
        $category = DB::table('categories')->insertGetId(['type' => 'expense', 'name' => 'Bibit uji']);
        $this->tx('farm_expense', ['crop_cycle_id' => $cycle, 'category_id' => $category, 'amount' => '500']);
        $this->tx('harvest', ['crop_cycle_id' => $cycle, 'items' => [$this->item('100', '5')], 'weights' => [['product_id' => $this->grade->product_id, 'gross' => '100', 'tare' => '0']]]);
        $this->tx('sale', ['party_id' => $this->customer->id, 'items' => [$this->item('100', '10')]]);
        $payment = $this->tx('customer_receipt', ['party_id' => $this->customer->id, 'amount' => '800', 'deduction' => '200']);
        $reports = app(Reports::class);
        $filter = $reports->filters(['from' => '2026-11-27', 'to' => '2026-11-27']);
        $this->assertSame('800.00', $reports->farms($filter)[0]['revenue']);
        $this->assertSame('300.00', $reports->farms($filter)[0]['profit']);
        $this->tx('reversal', ['reference_id' => $payment->id, 'operational_date' => '2026-11-28', 'notes' => 'Potongan dibatalkan']);
        $filter['to'] = '2026-11-28';
        $this->assertSame('1000.00', $reports->farms($filter)[0]['revenue']);
        $this->assertSame('500.00', $reports->farms($filter)[0]['profit']);
    }

    public function test_price_history_search_finds_the_vegetable_name(): void
    {
        DB::table('price_histories')->insert(['product_grade_id' => $this->grade->id, 'effective_date' => '2026-11-27', 'side' => 'sell', 'price' => '12345', 'reason' => 'Harga disepakati', 'user_id' => $this->owner->id]);
        $this->get(route('master.index', ['kind' => 'prices', 'q' => 'Sayur operasional']))->assertOk()->assertViewHas('rows', fn ($rows) => $rows->count() === 1);
    }
}
