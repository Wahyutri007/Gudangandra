<?php

namespace Tests\Feature;

use App\Models\DailyClosing;
use App\Models\Document;
use App\Models\InventoryLot;
use App\Models\Party;
use App\Models\Product;
use App\Models\ProductGrade;
use App\Models\User;
use App\Services\Backup;
use App\Services\Closing;
use App\Services\Ledger;
use App\Services\Reports;
use App\Services\Warehouse;
use App\Support\Decimal;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class WarehouseTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Party $farmer;

    private Party $customer;

    private Party $vendor;

    private Party $employee;

    private ProductGrade $grade;

    private int $cash;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo(Carbon::parse('2026-11-11 12:00:00', 'Asia/Jakarta'));
        $this->owner = User::factory()->create(['role' => 'owner', 'active' => true]);
        foreach (['farmer', 'customer', 'vendor', 'employee'] as $type) {
            $this->$type = Party::create(['type' => $type, 'name' => 'Test '.$type]);
        }
        $p = Product::create(['name' => 'Tomat']);
        $this->grade = ProductGrade::create(['product_id' => $p->id, 'name' => 'A']);
        $this->cash = DB::table('cash_accounts')->value('id');
        $this->tx('opening', ['operational_date' => '2026-11-01', 'account_code' => 'CASH', 'amount' => '50000000']);
    }

    private function tx(string $type, array $data = []): Document
    {
        return app(Warehouse::class)->submit($this->owner, $type, array_replace(['operational_date' => '2026-11-11', 'idempotency_key' => (string) Str::uuid(), 'status' => 'final', 'cash_account_id' => $this->cash, 'notes' => 'Disepakati pemilik'], $data));
    }

    private function buy(array $data = []): Document
    {
        return $this->tx('purchase', array_replace(['party_id' => $this->farmer->id, 'weights' => [['product_id' => $this->grade->product_id, 'gross' => '100', 'tare' => '0']], 'items' => [$this->item('100', '5000')]], $data));
    }

    private function sell(string $qty = '70', string $price = '7000', array $data = []): Document
    {
        return $this->tx('sale', array_replace(['party_id' => $this->customer->id, 'items' => [$this->item($qty, $price)]], $data));
    }

    private function item(string $qty, string $price, string $disposition = 'saleable'): array
    {
        return ['product_grade_id' => $this->grade->id, 'quantity' => $qty, 'price' => $price, 'price_reason' => 'Kualitas disepakati', 'disposition' => $disposition];
    }

    private function bal(string $code, ?int $party = null): string
    {
        return app(Ledger::class)->balance($code, $party);
    }

    public function test_repeated_weighing_and_tare_match_net_weight(): void
    {
        $b = $this->buy(['weights' => [['product_id' => $this->grade->product_id, 'gross' => '35.5', 'tare' => '0'], ['product_id' => $this->grade->product_id, 'gross' => '42', 'tare' => '1'], ['product_id' => $this->grade->product_id, 'gross' => '28.5', 'tare' => '1']], 'items' => [$this->item('104', '5000')]]);
        $this->assertCount(3, $b->weighings);
        $this->assertSame('520000.00', $b->total);
        $this->assertSame('104.000', InventoryLot::first()->remaining_quantity);
    }

    public function test_sorting_grades_and_reject_conserve_weight_and_value(): void
    {
        $g = ProductGrade::create(['product_id' => $this->grade->product_id, 'name' => 'B']);
        $second = $this->item('30', '3000');
        $second['product_grade_id'] = $g->id;
        $b = $this->buy(['items' => [$this->item('60', '5000'), $second, $this->item('10', '0', 'reject')]]);
        $this->assertSame('390000.00', $b->total);
        $this->assertSame('390000.00', $this->bal('INVENTORY'));
        $this->assertCount(2, InventoryLot::all());
    }

    public function test_sorting_mismatch_rolls_back_everything(): void
    {
        try {
            $this->buy(['items' => [$this->item('99', '5000')]]);
            $this->fail('Mismatch accepted');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('netto', $e->getMessage());
        }
        $this->assertSame(0, Document::where('type', 'purchase')->count());
        $this->assertSame(0, InventoryLot::count());
    }

    public function test_single_grade_and_special_price_are_snapshotted(): void
    {
        $b = $this->buy(['items' => [$this->item('100', '5300')]]);
        DB::table('price_histories')->insert(['product_grade_id' => $this->grade->id, 'effective_date' => '2026-11-11', 'side' => 'buy', 'price' => '1000', 'reason' => 'Harga baru', 'user_id' => $this->owner->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame('530000.00', $b->fresh()->total);
        $this->assertSame('5300.00', $b->items->first()->price);
    }

    public function test_legacy_customer_price_does_not_override_general_daily_price(): void
    {
        foreach ([[null, '7000'], [$this->customer->id, '6800']] as [$party,$price]) {
            DB::table('price_histories')->insert(['product_grade_id' => $this->grade->id, 'party_id' => $party, 'effective_date' => '2026-11-11', 'side' => 'sell', 'price' => $price, 'reason' => 'Kesepakatan', 'user_id' => $this->owner->id, 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->assertSame(0, bccomp('7000', app(Warehouse::class)->price($this->grade->id, '2026-11-11', 'sell'), 2));
    }

    public function test_advance_larger_than_harvest_and_full_deduction(): void
    {
        $this->tx('advance', ['party_id' => $this->farmer->id, 'amount' => '450000']);
        $b = $this->buy(['weights' => [['product_id' => $this->grade->product_id, 'gross' => '60', 'tare' => '0']], 'items' => [$this->item('60', '5000')], 'deduction' => '300000']);
        $this->assertSame('150000.00', $this->bal('AR_FARMER', $this->farmer->id));
        $this->assertSame('0.00', $this->bal('AP_FARMER', $this->farmer->id));
        $this->assertSame('0.00', app(Ledger::class)->outstanding($b));
    }

    public function test_partial_deduction_and_payment_keep_debts_separate(): void
    {
        $this->tx('advance', ['party_id' => $this->farmer->id, 'amount' => '200000']);
        $b = $this->buy(['deduction' => '100000', 'paid' => '200000']);
        $this->assertSame('100000.00', $this->bal('AR_FARMER', $this->farmer->id));
        $this->assertSame('-200000.00', $this->bal('AP_FARMER', $this->farmer->id));
        $this->assertSame('200000.00', app(Ledger::class)->outstanding($b));
    }

    public function test_direct_farmer_repayment_does_not_increase_revenue(): void
    {
        $this->tx('advance', ['party_id' => $this->farmer->id, 'amount' => '200000']);
        $this->tx('farmer_repayment', ['party_id' => $this->farmer->id, 'amount' => '50000']);
        $this->assertSame('150000.00', $this->bal('AR_FARMER', $this->farmer->id));
        $this->assertSame('0.00', $this->bal('REVENUE'));
    }

    public function test_fertilizer_creates_two_separate_balances_and_vendor_payment_once(): void
    {
        $this->tx('fertilizer', ['party_id' => $this->farmer->id, 'related_party_id' => $this->vendor->id, 'amount' => '300000']);
        $this->assertSame('300000.00', $this->bal('AR_FARMER', $this->farmer->id));
        $this->assertSame('-300000.00', $this->bal('AP_VENDOR', $this->vendor->id));
        $this->tx('vendor_payment', ['party_id' => $this->vendor->id, 'amount' => '300000']);
        $this->assertSame('300000.00', $this->bal('AR_FARMER', $this->farmer->id));
        $this->assertSame('0.00', $this->bal('AP_VENDOR', $this->vendor->id));
        $this->assertSame('0.00', $this->bal('OPEX'));
    }

    public function test_installments_and_payment_spanning_invoices(): void
    {
        $this->buy();
        $s1 = $this->sell('50', '10000');
        $s2 = $this->sell('50', '10000');
        $this->tx('customer_receipt', ['party_id' => $this->customer->id, 'amount' => '700000']);
        $this->assertSame('0.00', app(Ledger::class)->outstanding($s1));
        $this->assertSame('300000.00', app(Ledger::class)->outstanding($s2));
        $this->assertSame('1000000.00', bcsub('0', $this->bal('REVENUE'), 2));
        $this->assertSame('300000.00', $this->bal('AR_CUSTOMER', $this->customer->id));
    }

    public function test_explicit_allocations_reject_other_customer_and_overpayment(): void
    {
        $this->buy();
        $sale = $this->sell();
        $other = Party::create(['name' => 'Other', 'type' => 'customer']);
        $this->expectException(ValidationException::class);
        $this->tx('customer_receipt', ['party_id' => $other->id, 'amount' => '100000', 'allocations' => [['invoice_id' => $sale->id, 'amount' => '100000']]]);
    }

    public function test_fifo_and_unsold_stock_keep_remaining_cost(): void
    {
        $this->buy();
        $this->buy(['weights' => [['product_id' => $this->grade->product_id, 'gross' => '50', 'tare' => '0']], 'items' => [$this->item('50', '6000')]]);
        $s = $this->sell('120');
        $this->assertSame('620000.00', $s->cost);
        $this->assertSame('180000.00', $this->bal('INVENTORY'));
        $this->assertSame('30.000', InventoryLot::orderByDesc('id')->first()->remaining_quantity);
    }

    public function test_rotten_stock_loss_does_not_reduce_farmer_right_or_double_cogs(): void
    {
        $b = $this->buy();
        $this->sell();
        $this->tx('loss', ['items' => [$this->item('30', '0')], 'notes' => 'Busuk dan dibuang']);
        $s = app(Reports::class)->summary('2026-11-11', '2026-11-11');
        $this->assertSame('490000.00', $s['revenue']);
        $this->assertSame('350000.00', $s['cogs']);
        $this->assertSame('150000.00', $s['loss']);
        $this->assertSame('-10000.00', $s['net_profit']);
        $this->assertSame('500000.00', app(Ledger::class)->outstanding($b));
        $this->assertSame('0.00', $s['inventory']);
    }

    public function test_discounted_sale_records_actual_negative_margin(): void
    {
        $this->buy();
        $this->sell('100', '4000');
        $s = app(Reports::class)->summary('2026-11-11', '2026-11-11');
        $this->assertSame('-100000.00', $s['gross_profit']);
        $this->assertSame('0.00', $s['loss']);
    }

    public function test_stock_cannot_be_sold_twice_and_failed_sale_is_atomic(): void
    {
        $this->buy();
        $this->sell('100');
        try {
            $this->sell('1');
            $this->fail('Negative stock accepted');
        } catch (ValidationException) {
        }
        $this->assertSame(1, Document::where('type', 'sale')->count());
        $this->assertSame('0.000', InventoryLot::first()->remaining_quantity);
    }

    public function test_idempotency_key_does_not_duplicate_stock_or_debt(): void
    {
        $key = (string) Str::uuid();
        $a = $this->buy(['idempotency_key' => $key]);
        $b = $this->buy(['idempotency_key' => $key]);
        $this->assertSame($a->id, $b->id);
        $this->assertSame(1, InventoryLot::count());
        $this->assertSame('-500000.00', $this->bal('AP_FARMER', $this->farmer->id));
    }

    public function test_changed_request_cannot_reuse_idempotency_key(): void
    {
        $key = (string) Str::uuid();
        $this->buy(['idempotency_key' => $key]);
        $this->expectException(ValidationException::class);
        $this->buy(['idempotency_key' => $key, 'paid' => '100']);
    }

    public function test_return_restores_original_cost_and_reduces_receivable(): void
    {
        $this->buy();
        $sale = $this->sell('70');
        $r = $this->tx('return', ['reference_id' => $sale->id, 'items' => [['original_item_id' => $sale->items->first()->id, 'quantity' => '20']]]);
        $this->assertSame('100000.00', $r->cost);
        $this->assertSame('350000.00', $this->bal('AR_CUSTOMER', $this->customer->id));
        $this->assertSame('250000.00', $this->bal('INVENTORY'));
    }

    public function test_return_after_full_payment_refunds_cash_without_negative_receivable(): void
    {
        $this->buy();
        $s = $this->sell('70', '7000', ['paid' => '490000']);
        $r = $this->tx('return', ['reference_id' => $s->id, 'items' => [['original_item_id' => $s->items->first()->id, 'quantity' => '20']]]);
        $this->assertSame('140000.00', $r->paid);
        $this->assertSame('0.00', $this->bal('AR_CUSTOMER', $this->customer->id));
    }

    public function test_excess_return_is_rejected(): void
    {
        $this->buy();
        $s = $this->sell('70');
        $this->tx('return', ['reference_id' => $s->id, 'items' => [['original_item_id' => $s->items->first()->id, 'quantity' => '50']]]);
        $this->expectException(ValidationException::class);
        $this->tx('return', ['reference_id' => $s->id, 'items' => [['original_item_id' => $s->items->first()->id, 'quantity' => '21']]]);
    }

    public function test_paid_reject_is_loss_but_unpaid_reject_is_not(): void
    {
        $this->buy(['items' => [$this->item('80', '5000'), $this->item('10', '1000', 'reject'), $this->item('10', '0', 'reject')]]);
        $this->assertSame('10000.00', $this->bal('LOSS'));
        $this->assertSame('400000.00', $this->bal('INVENTORY'));
        $this->assertSame('-410000.00', $this->bal('AP_FARMER', $this->farmer->id));
    }

    public function test_write_down_preserves_quantity_and_later_sale_uses_reduced_basis(): void
    {
        $this->buy();
        $this->tx('write_down', ['inventory_lot_id' => InventoryLot::first()->id, 'amount' => '100000']);
        $s = $this->sell('100');
        $this->assertSame('400000.00', $s->cost);
        $this->assertSame('100000.00', $this->bal('LOSS'));
    }

    public function test_cash_transfer_is_not_income_and_insufficient_cash_is_rejected(): void
    {
        $to = DB::table('cash_accounts')->insertGetId(['name' => 'Bank', 'kind' => 'bank', 'active' => true]);
        $this->tx('transfer', ['destination_cash_account_id' => $to, 'amount' => '1000000']);
        $this->assertSame('50000000.00', $this->bal('CASH'));
        $this->assertSame('0.00', $this->bal('REVENUE'));
        $this->expectException(ValidationException::class);
        $this->tx('advance', ['party_id' => $this->farmer->id, 'cash_account_id' => $to, 'amount' => '1000001']);
    }

    public function test_farm_transfer_capitalizes_cost_without_farmer_debt(): void
    {
        $farm = DB::table('farms')->insertGetId(['name' => 'Kebun 1']);
        $cycle = DB::table('crop_cycles')->insertGetId(['farm_id' => $farm, 'name' => 'Tomat 2026', 'started_on' => '2026-10-01']);
        $cat = DB::table('categories')->insertGetId(['type' => 'expense', 'name' => 'Bibit']);
        $this->tx('farm_expense', ['crop_cycle_id' => $cycle, 'category_id' => $cat, 'amount' => '500000']);
        $this->tx('harvest', ['crop_cycle_id' => $cycle, 'weights' => [['product_id' => $this->grade->product_id, 'gross' => '100', 'tare' => '0']], 'items' => [$this->item('100', '5000')]]);
        $this->assertSame('500000.00', $this->bal('INVENTORY'));
        $this->assertSame('0.00', $this->bal('FARM_WIP'));
        $this->assertSame('0.00', $this->bal('AP_FARMER'));
    }

    public function test_payroll_deduction_and_later_payment_count_expense_once(): void
    {
        $this->tx('employee_advance', ['party_id' => $this->employee->id, 'amount' => '200000']);
        $this->tx('payroll', ['party_id' => $this->employee->id, 'amount' => '1000000', 'deduction' => '200000', 'paid' => '300000']);
        $this->tx('payroll_payment', ['party_id' => $this->employee->id, 'amount' => '500000']);
        $this->assertSame('1000000.00', $this->bal('OPEX'));
        $this->assertSame('0.00', $this->bal('AR_EMPLOYEE'));
        $this->assertSame('0.00', $this->bal('AP_PAYROLL'));
    }

    public function test_automatic_closing_repeated_recovery_preserves_drafts(): void
    {
        $b = $this->buy(['operational_date' => '2026-11-09']);
        $draft = $this->buy(['operational_date' => '2026-11-10', 'status' => 'waiting']);
        $service = app(Closing::class);
        $service->recover();
        $count = DailyClosing::count();
        $service->recover();
        $service->close('2026-11-09');
        $this->assertSame($count, DailyClosing::count());
        $this->assertSame('waiting', $draft->fresh()->status);
        $this->assertSame('auto_unverified', DailyClosing::whereDate('operational_date', '2026-11-09')->first()->status);
        $this->assertSame('500000.00', $this->bal('INVENTORY'));
    }

    public function test_closed_date_rejects_new_post_and_reversal_on_open_date_is_audited(): void
    {
        $b = $this->buy(['operational_date' => '2026-11-10']);
        app(Closing::class)->close('2026-11-10');
        $snapshot = DailyClosing::whereDate('operational_date', '2026-11-10')->first()->summary;
        try {
            $this->buy(['operational_date' => '2026-11-10']);
            $this->fail('Closed date accepted');
        } catch (ValidationException) {
        }
        $this->tx('reversal', ['reference_id' => $b->id, 'notes' => 'Nota salah, dibatalkan pemilik']);
        $this->assertSame('0.00', $this->bal('INVENTORY'));
        $this->assertSame('reversed', $b->fresh()->status);
        $this->assertSame($snapshot, DailyClosing::whereDate('operational_date', '2026-11-10')->first()->summary);
        $this->assertDatabaseHas('audit_logs', ['action' => 'document.final', 'entity_id' => $b->id]);
    }

    public function test_closing_cash_verification_records_difference(): void
    {
        $c = app(Closing::class)->close('2026-11-11', true, $this->owner);
        $this->assertNull($c->verified_at);
        app(Closing::class)->verify($c, $this->owner, [$this->cash => '49999000']);
        $this->assertSame('review', $c->fresh()->status);
        $this->assertSame('-1000.00', $c->fresh()->cash_verification[0]['difference']);
    }

    public function test_all_journals_balance_and_inventory_reconciles(): void
    {
        $this->buy();
        $this->sell();
        $this->tx('customer_receipt', ['party_id' => $this->customer->id, 'amount' => '100000']);
        $entries = DB::table('journal_lines')->selectRaw('journal_entry_id,SUM(debit) as debit,SUM(credit) as credit')->groupBy('journal_entry_id')->get();
        foreach ($entries as $e) {
            $this->assertSame(0, bccomp((string) $e->debit, (string) $e->credit, 2));
        }
        $this->assertSame('150000.00', $this->bal('INVENTORY'));
        $this->assertSame('390000.00', $this->bal('AR_CUSTOMER', $this->customer->id));
    }

    public function test_http_pages_exports_and_print_are_real_and_authorized(): void
    {
        $b = $this->buy();
        $this->actingAs($this->owner);
        foreach (['/', '/menu', '/transaksi/purchase', '/transaksi/purchase/baru', '/nota/'.$b->id, '/stok', '/master/farmers', '/master/products', '/laporan', '/tutup-buku', '/pengaturan', '/arsip'] as $url) {
            $this->get($url)->assertOk();
        }
        foreach (['financial', 'transactions', 'stock', 'items', 'sorting', 'ledger', 'loss', 'farms'] as $mode) {
            $this->get('/laporan?mode='.$mode)->assertOk();
        }
        $this->get('/laporan/ekspor/csv')->assertOk()->assertDownload();
        $this->get('/laporan/ekspor/xlsx')->assertOk()->assertDownload();
        $this->get('/laporan/ekspor/pdf')->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get('/nota/'.$b->id.'/cetak?width=58')->assertOk()->assertSee('48mm', false);
        $this->get('/nota/'.$b->id.'/cetak?width=80')->assertOk()->assertSee('70mm', false);
    }

    public function test_warehouse_role_cannot_view_finance_or_override_prices(): void
    {
        $user = User::factory()->create(['role' => 'warehouse', 'active' => true]);
        $this->actingAs($user);
        foreach (['/laporan', '/master/users', '/pengaturan', '/transaksi/opening/baru'] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->expectException(AuthorizationException::class);
        app(Warehouse::class)->submit($user, 'purchase', ['operational_date' => '2026-11-11', 'idempotency_key' => (string) Str::uuid(), 'status' => 'final', 'party_id' => $this->farmer->id, 'weights' => [['product_id' => $this->grade->product_id, 'gross' => '100', 'tare' => '0']], 'items' => [$this->item('100', '5000')]]);
    }

    public function test_backup_is_encrypted_and_restore_refuses_existing_operational_data(): void
    {
        $this->buy();
        $path = app(Backup::class)->create();
        $zip = new \ZipArchive;
        $zip->open($path);
        $data = $zip->getFromName('tables/parties.enc');
        $zip->close();
        $this->assertStringNotContainsString('Test farmer', $data);
        $this->expectException(\RuntimeException::class);
        app(Backup::class)->restore($path);
    }

    public function test_backup_round_trip_into_new_database_preserves_balances(): void
    {
        $this->buy();
        $this->sell();
        $path = app(Backup::class)->create();
        $old = config('database.default');
        $target=null;
        if(config('database.default')==='mysql') {
            $target='gudangandra_'.bin2hex(random_bytes(4)).'_restore_qa';
            $connection=config('database.connections.mysql');
            config(['database.connections.restore_admin'=>$connection]);
            DB::connection('restore_admin')->statement('CREATE DATABASE `'.$target.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
            config(['database.connections.restore_test'=>array_replace($connection,['database'=>$target])]);
        } else config(['database.connections.restore_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true]]);
        config(['database.default' => 'restore_test']);
        try {
            $this->artisan('migrate', ['--database' => 'restore_test', '--force' => true])->assertExitCode(0);
            app(Backup::class)->restore($path);
            $this->assertSame('150000.00', app(Ledger::class)->balance('INVENTORY'));
            $this->assertSame('490000.00', app(Ledger::class)->balance('AR_CUSTOMER', $this->customer->id));
            $this->assertSame(3, Document::count());
        } finally {
            config(['database.default' => $old]);
            DB::purge('restore_test');
            if($target && preg_match('/^gudangandra_[0-9a-f]{8}_restore_qa$/D',$target)) {
                DB::connection('restore_admin')->statement('DROP DATABASE `'.$target.'`');DB::purge('restore_admin');
            }
        }
    }

    public function test_payment_reversal_restores_invoice_balance_and_preserves_history(): void
    {
        $this->buy();
        $sale = $this->sell();
        $payment = $this->tx('customer_receipt', ['party_id' => $this->customer->id, 'amount' => '100000']);
        $this->tx('reversal', ['reference_id' => $payment->id]);
        $this->assertSame('490000.00', app(Ledger::class)->outstanding($sale));
        $this->assertSame('490000.00', $this->bal('AR_CUSTOMER', $this->customer->id));
        $this->assertSame(2, DB::table('payment_allocations')->count());
    }

    public function test_advance_cannot_be_reversed_after_repayment_without_reversing_repayment(): void
    {
        $advance = $this->tx('advance', ['party_id' => $this->farmer->id, 'amount' => '200000']);
        $this->tx('farmer_repayment', ['party_id' => $this->farmer->id, 'amount' => '100000']);
        try {
            $this->tx('reversal', ['reference_id' => $advance->id]);
            $this->fail('Negative receivable accepted');
        } catch (ValidationException) {
        }
        $this->assertSame('100000.00', $this->bal('AR_FARMER', $this->farmer->id));
        $this->assertSame('final', $advance->fresh()->status);
    }

    public function test_multigrade_financial_filter_only_counts_selected_grade(): void
    {
        $grade2 = ProductGrade::create(['product_id' => $this->grade->product_id, 'name' => 'B']);
        $other = $this->item('50', '3000');
        $other['product_grade_id'] = $grade2->id;
        $this->buy(['items' => [$this->item('50', '5000'), $other]]);
        $other['price'] = '4000';
        $this->tx('sale', ['party_id' => $this->customer->id, 'items' => [$this->item('50', '7000'), $other]]);
        $summary = app(Reports::class)->summary('2026-11-11', '2026-11-11', grade: $this->grade->id);
        $this->assertSame('350000.00', $summary['revenue']);
        $this->assertSame('250000.00', $summary['cogs']);
        $this->assertSame('100000.00', $summary['net_profit']);
    }

    public function test_multiple_partial_returns_cannot_overrefund_rounding(): void
    {
        $this->buy(['weights' => [['product_id' => $this->grade->product_id, 'gross' => '0.003', 'tare' => '0']], 'items' => [$this->item('0.003', '5')]]);
        $sale = $this->sell('0.003', '5');
        foreach (range(1, 3) as $_) {
            $this->tx('return', ['reference_id' => $sale->id, 'items' => [['original_item_id' => $sale->items->first()->id, 'quantity' => '0.001']]]);
        }
        $this->assertSame('0.00', $this->bal('AR_CUSTOMER'));
        $this->assertSame('0.00', $this->bal('REVENUE'));
        $this->assertSame('0.02', $this->bal('INVENTORY'));
    }

    public function test_recovery_fills_gaps_before_a_later_manual_closing(): void
    {
        app(Closing::class)->close('2026-11-10', true, $this->owner);
        app(Closing::class)->recover();
        $this->assertSame(10, DailyClosing::where('status', '!=', 'open')->count());
        $this->assertDatabaseHas('daily_closings', ['operational_date' => '2026-11-05', 'status' => 'auto_unverified']);
    }

    public function test_draft_can_be_moved_from_closed_date_and_is_finalized_once(): void
    {
        $draft = $this->buy(['status' => 'waiting', 'operational_date' => '2026-11-10']);
        app(Closing::class)->close('2026-11-10');
        $data = array_replace($draft->payload, ['status' => 'final', 'operational_date' => '2026-11-11']);
        $doc = app(Warehouse::class)->submit($this->owner, 'purchase', $data, $draft);
        $again = app(Warehouse::class)->submit($this->owner, 'purchase', $data, $draft);
        $this->assertSame($doc->id, $again->id);
        $this->assertSame(1, InventoryLot::count());
        $this->assertSame('500000.00', $this->bal('INVENTORY'));
    }

    public function test_authentication_active_status_master_immutability_and_uploads(): void
    {
        $this->post('/login', ['email' => $this->owner->email, 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->post('/login', ['email' => $this->owner->email, 'password' => 'password'])->assertRedirect('/');
        $home = $this->actingAs($this->owner)->get('/')->assertHeader('Cache-Control');
        $this->assertTrue($home->headers->hasCacheControlDirective('no-store'));
        $this->assertTrue($home->headers->hasCacheControlDirective('private'));
        $this->post('/master/farmers/'.$this->farmer->id.'/status')->assertRedirect();
        $this->assertDatabaseHas('parties', ['id' => $this->farmer->id, 'active' => false]);
        $this->farmer->update(['active' => true]);
        $b = $this->buy();
        Storage::fake('local');
        $this->post('/nota/'.$b->id.'/bukti', ['evidence' => UploadedFile::fake()->create('bad.php', 1, 'application/x-php')])->assertSessionHasErrors('evidence');
        $this->post('/nota/'.$b->id.'/bukti', ['evidence' => UploadedFile::fake()->image('proof.png')])->assertRedirect();
        $this->assertNotNull($b->fresh()->evidence_path);
        $this->get('/nota/'.$b->id.'/bukti')->assertOk();
        $this->owner->update(['active' => false]);
        $this->get('/')->assertRedirect('/login');
    }

    public function test_exported_financial_values_match_report_source_and_xlsx_is_readable(): void
    {
        $this->buy();
        $this->sell();
        $this->actingAs($this->owner);
        $f = app(Reports::class)->filters(['from' => '2026-11-11', 'to' => '2026-11-11']);
        $expected = iterator_to_array(app(Reports::class)->exportRows('financial', $f));
        $csv = $this->get('/laporan/ekspor/csv?from=2026-11-11&to=2026-11-11')->streamedContent();
        $this->assertStringContainsString('490000.00', $csv);
        $this->assertSame('490000.00', $expected[1][1]);
        $xlsx = $this->get('/laporan/ekspor/xlsx?from=2026-11-11&to=2026-11-11')->streamedContent();
        $path = tempnam(sys_get_temp_dir(), 'andra-export-');
        file_put_contents($path, $xlsx);
        $book = IOFactory::load($path);
        $this->assertSame('490000.00', $book->getActiveSheet()->getCell('B5')->getValue());
        $book->disconnectWorksheets();
    }

    public function test_return_reversal_and_replacement_conserve_quantity_cost_and_revenue(): void
    {
        $this->buy();
        $sale = $this->sell('70', '7000', ['paid' => '490000']);
        $data = ['reference_id' => $sale->id, 'items' => [['original_item_id' => $sale->items->first()->id, 'quantity' => '20']]];
        $return = $this->tx('return', $data);
        $this->tx('reversal', ['reference_id' => $return->id]);
        $this->tx('return', $data);
        $this->assertSame('250000.00', $this->bal('INVENTORY'));
        $this->assertSame('0.00', $this->bal('AR_CUSTOMER'));
        $this->assertSame('-350000.00', $this->bal('REVENUE'));
        $this->assertSame('250000.00', $this->bal('COGS'));
    }

    public function test_loss_report_tracks_origin_batch_and_paid_reject(): void
    {
        $this->buy(['items' => [$this->item('90', '5000'), $this->item('10', '1000', 'reject')]]);
        $this->tx('loss', ['items' => [$this->item('30', '0')], 'notes' => 'Busuk setelah dibeli']);
        $f = app(Reports::class)->filters(['from' => '2026-11-11', 'to' => '2026-11-11', 'party_id' => $this->farmer->id]);
        $rows = app(Reports::class)->losses($f)->get();
        $this->assertCount(2, $rows);
        $this->assertSame('160000.00', Decimal::sum($rows->pluck('loss')));
        $this->assertSame('Test farmer', $rows[0]->farmer);
    }

    public function test_farm_report_follows_sales_and_losses_to_original_farm(): void
    {
        $farm = DB::table('farms')->insertGetId(['name' => 'Kebun 1']);
        $cycle = DB::table('crop_cycles')->insertGetId(['farm_id' => $farm, 'name' => 'Tomat', 'started_on' => '2026-10-01']);
        $cat = DB::table('categories')->insertGetId(['type' => 'expense', 'name' => 'Bibit']);
        $this->tx('farm_expense', ['crop_cycle_id' => $cycle, 'category_id' => $cat, 'amount' => '500000']);
        $this->tx('harvest', ['crop_cycle_id' => $cycle, 'weights' => [['product_id' => $this->grade->product_id, 'gross' => '100', 'tare' => '0']], 'items' => [$this->item('100', '5000')]]);
        $this->sell();
        $this->tx('loss', ['items' => [$this->item('30', '0')]]);
        $f = app(Reports::class)->filters(['from' => '2026-11-11', 'to' => '2026-11-11']);
        $r = app(Reports::class)->farms($f)[0];
        $this->assertSame('100.000', $r['harvest']);
        $this->assertSame('5000.00', $r['per_kg']);
        $this->assertSame('490000.00', $r['revenue']);
        $this->assertSame('-10000.00', $r['profit']);
        $this->assertSame('0.00', $r['wip']);
    }

    public function test_month_filter_does_not_overflow_on_the_thirty_first(): void
    {
        $this->travelTo(Carbon::parse('2026-03-31 12:00:00', 'Asia/Jakarta'));
        $f = app(Reports::class)->filters(['month' => '2026-02']);
        $this->assertSame('2026-02-01', $f['from']);
        $this->assertSame('2026-02-28', $f['to']);
    }

    public function test_cancelled_draft_has_no_inventory_or_journal(): void
    {
        $d = $this->buy(['status' => 'draft']);
        $this->actingAs($this->owner)->post('/nota/'.$d->id.'/batal', ['reason' => 'Petani tidak jadi menyerahkan sayur'])->assertRedirect();
        $this->assertSame('cancelled', $d->fresh()->status);
        $this->assertSame(0, InventoryLot::count());
        $this->assertDatabaseMissing('journal_entries', ['document_id' => $d->id]);
    }
    public function test_party_ledgers_render_for_farmers_customers_vendors_and_employees(): void
    {
        $this->buy();$this->sell();$this->actingAs($this->owner);
        foreach([$this->farmer,$this->customer,$this->vendor,$this->employee] as $party)$this->get('/buku-besar/'.$party->id)->assertOk()->assertSee($party->name);
    }
}
