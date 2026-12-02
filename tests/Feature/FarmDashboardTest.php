<?php

namespace Tests\Feature;

use App\Livewire\QuickEntry;
use App\Livewire\TransactionForm;
use App\Models\Document;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Services\FarmCosts;
use App\Services\FarmDashboard;
use App\Services\Reports;
use App\Services\Warehouse;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class FarmDashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private int $farmA;

    private int $farmB;

    private int $cash;

    private Product $product;

    private int $grade;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-28 10:00', 'Asia/Jakarta'));
        $this->owner = User::factory()->create(['role' => 'owner', 'active' => true]);
        $this->actingAs($this->owner);
        $this->farmA = DB::table('farms')->insertGetId(['name' => 'Ladang uji A', 'active' => true]);
        $this->farmB = DB::table('farms')->insertGetId(['name' => 'Ladang uji B', 'active' => true]);
        $this->cash = DB::table('cash_accounts')->where('active', true)->value('id');
        $this->product = Product::create(['name' => 'Tomat ladang uji', 'active' => true]);
        $this->grade = $this->product->grades()->create(['name' => 'A', 'active' => true])->id;
        foreach ([$this->farmA, $this->farmB] as $farm) DB::table('farm_products')->insert(['farm_id' => $farm, 'product_id' => $this->product->id]);
    }

    private function tx(string $type, array $data, string $date = '2026-11-01'): Document
    {
        return app(Warehouse::class)->submit($this->owner, $type, $data + [
            'operational_date' => $date, 'status' => 'final', 'cash_account_id' => $this->cash,
            'idempotency_key' => (string) Str::uuid(),
        ]);
    }

    private function harvest(int $farm, string $quantity, int $number, string $date = '2026-11-02'): Document
    {
        return $this->tx('harvest', ['farm_id' => $farm,
            'items' => [['product_grade_id' => $this->grade, 'quantity' => $quantity, 'price' => '10000', 'harvest_number' => $number]],
            'weights' => [['product_id' => $this->product->id, 'gross' => $quantity, 'tare' => '0']],
        ], $date);
    }

    public function test_farm_creation_and_edit_save_multiple_planted_products_atomically(): void
    {
        $second = Product::create(['name' => 'Cabai ladang uji', 'active' => true]);
        $this->post(route('master.save', 'farms'), ['name' => 'Ladang tanaman', 'location' => 'Payakumbuh',
            'plants_present' => '1', 'product_ids' => [$this->product->id, $second->id]])->assertRedirect();
        $farm = DB::table('farms')->where('name', 'Ladang tanaman')->value('id');
        $this->assertDatabaseHas('farm_products', ['farm_id' => $farm, 'product_id' => $this->product->id]);
        $this->assertDatabaseHas('farm_products', ['farm_id' => $farm, 'product_id' => $second->id]);
        $this->post(route('master.save', ['farms', $farm]), ['name' => 'Ladang tanaman', 'plants_present' => '1', 'product_ids' => [$second->id]])->assertRedirect();
        $this->assertDatabaseMissing('farm_products', ['farm_id' => $farm, 'product_id' => $this->product->id]);
        $this->post(route('master.save', 'farms'), ['name' => 'Tidak valid', 'product_ids' => [999999]])->assertSessionHasErrors('product_ids.0');
        $this->assertDatabaseMissing('farms', ['name' => 'Tidak valid']);
        $this->get(route('master.index', 'farms'))->assertOk()->assertSee('Tanaman di ladang')->assertSee('Cabai ladang uji');
    }

    public function test_own_harvest_saves_manual_numbers_and_suggests_per_farm_and_product(): void
    {
        $this->tx('opening', ['account_code' => 'CASH', 'amount' => '1000000']);
        $category = DB::table('categories')->where('type', 'farm_expense')->value('id');
        $this->tx('farm_expense', ['farm_id' => $this->farmA, 'category_id' => $category, 'amount' => '600000']);
        foreach ([1, 15, 16, 17] as $number) {
            $doc = $this->harvest($this->farmA, '1', $number);
            $this->assertSame($number, (int) $doc->items->first()->harvest_number);
        }
        $this->assertSame(18, app(FarmCosts::class)->nextHarvest($this->farmA, $this->product->id));
        $this->assertSame(1, app(FarmCosts::class)->nextHarvest($this->farmB, $this->product->id));
        $count = Document::count();
        try {
            $this->harvest($this->farmA, '1', 0);
            $this->fail('Harvest zero was accepted.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('form.items.0.harvest_number', $error->errors(), json_encode($error->errors()));
        }
        $this->assertSame($count, Document::count());
        $this->get(route('documents.show', $doc))->assertOk()->assertSee('Panen ke-17');
        Livewire::test(TransactionForm::class, ['type' => 'harvest'])->set('form.farm_id', $this->farmA)
            ->assertSet('form.items.0.harvest_number', null)->assertDontSee('Nomor lainnya (16+)');
        Livewire::test(QuickEntry::class, ['type' => 'purchase'])->call('selectProduct', $this->product->id)
            ->assertDontSee('Panen ke baris 1')->assertDontSee('Nomor lainnya (16+)')->assertSee('Tanggal transaksi');
    }

    public function test_new_own_harvest_keeps_date_tracking_after_a_draft_is_resumed(): void
    {
        $this->tx('opening', ['account_code' => 'CASH', 'amount' => '100000']);
        $category = DB::table('categories')->where('type', 'farm_expense')->value('id');
        $this->tx('farm_expense', ['farm_id' => $this->farmA, 'category_id' => $category, 'amount' => '100000']);
        Livewire::test(TransactionForm::class, ['type' => 'harvest'])
            ->set('form.farm_id', $this->farmA)->set('form.items.0.quantity', '2')
            ->set('form.items.0.price', '10000')
            ->set('form.weights.0.gross', '2')->assertSet('form.harvest_tracking', 'date')
            ->assertDontSee('Panen ke')->call('save', 'draft')->assertHasNoErrors();
        $draft = Document::where('type', 'harvest')->firstOrFail();
        Livewire::test(TransactionForm::class, ['type' => 'harvest', 'documentId' => $draft->id])
            ->assertSet('form.harvest_tracking', 'date')->call('save', 'final')->assertHasNoErrors();
        $saved = $draft->fresh();
        $this->assertSame('2026-11-28', $saved->operational_date->toDateString());
        $this->assertNull($saved->items->first()->harvest_number);
        $this->assertSame('2.000', $saved->items->first()->quantity);
    }

    public function test_dashboard_separates_material_spending_realized_profit_and_shared_wages_with_filters(): void
    {
        $this->tx('opening', ['account_code' => 'CASH', 'amount' => '1000000']);
        $category = DB::table('categories')->where('type', 'farm_expense')->value('id');
        foreach ([$this->farmA => '100000', $this->farmB => '200000'] as $farm => $amount) {
            $this->tx('farm_expense', ['farm_id' => $farm, 'category_id' => $category, 'amount' => $amount]);
        }
        $this->harvest($this->farmA, '10', 16);
        $this->harvest($this->farmB, '20', 17);
        $customer = Party::create(['name' => 'Pembeli ladang', 'type' => 'customer', 'active' => true]);
        $this->tx('sale', ['party_id' => $customer->id, 'items' => [['product_grade_id' => $this->grade, 'quantity' => '5', 'price' => '20000', 'price_reason' => 'Uji penjualan']]], '2026-11-03');
        $this->tx('loss', ['notes' => 'Sayur rusak', 'items' => [['product_grade_id' => $this->grade, 'quantity' => '1', 'price' => '0']]], '2026-11-03');
        $employee = Party::create(['name' => 'Karyawan bersama', 'type' => 'employee', 'active' => true]);
        $salary = $this->tx('payroll', ['party_id' => $employee->id, 'amount' => '30000'], '2026-11-03');
        $this->tx('payroll', ['party_id' => $employee->id, 'amount' => '99000', 'payroll_allocation' => 'warehouse'], '2026-11-03');
        $filters = app(Reports::class)->filters(['from' => '2026-11-01', 'to' => '2026-11-03']);
        $all = app(FarmDashboard::class)->data($filters);
        $this->assertSame('300000.00', $all['totals']['production']);
        $this->assertSame('30.000', $all['totals']['harvest']);
        $this->assertSame('40000.00', $all['totals']['profit']);
        $this->assertSame('-200000.00', $all['totals']['difference']);
        $this->assertSame('30000.00', $all['shared_wages']);
        $this->assertSame('10000.00', $all['after_wages']);
        $one = app(FarmDashboard::class)->data(array_replace($filters, ['farm_id' => $this->farmA]));
        $this->assertCount(1, $one['rows']);
        $this->assertSame('40000.00', $one['totals']['profit']);
        $this->assertNull($one['after_wages']);
        $picks = app(FarmDashboard::class)->harvests(array_replace($filters, ['farm_id' => $this->farmA, 'harvest_number' => 16]))->get();
        $this->assertCount(1, $picks);
        $this->assertSame(16, (int) $picks->first()->harvest_number);
        $nov1 = app(FarmDashboard::class)->data(array_replace($filters, ['to' => '2026-11-01', 'farm_id' => $this->farmA]));
        $this->assertSame('0.000', $nov1['totals']['harvest']);
        $this->assertSame('100000.00', $nov1['totals']['wip']);
        $this->tx('reversal', ['reference_id' => $salary->id, 'notes' => 'Koreksi gaji'], '2026-11-04');
        $reversed = app(FarmDashboard::class)->data(array_replace($filters, ['to' => '2026-11-04']));
        $this->assertSame('0.00', $reversed['shared_wages']);
        $this->assertSame('40000.00', $reversed['after_wages']);
        $unusedFarm = DB::table('farms')->insertGetId(['name' => 'Z ladang tanpa transaksi', 'active' => true]);
        $withUnused = app(FarmDashboard::class)->data($filters);
        $this->assertSame('300000.00', $withUnused['totals']['production']);
        $this->assertSame('0.00', collect($withUnused['rows'])->firstWhere('farm_id', $unusedFarm)['production']);
        $this->get(route('farms.dashboard', ['farm_id' => $this->farmA] + $filters))->assertOk()->assertSee('Dashboard ladang')->assertSee('Laba / rugi sebelum gaji bersama');
        $csv = $this->get(route('reports.export', ['format' => 'csv', 'mode' => 'farms', 'farm_id' => $this->farmA] + $filters));
        $this->assertStringContainsString('Ladang uji A', $csv->streamedContent());
        $this->assertStringNotContainsString('Ladang uji B', $csv->streamedContent());
    }

    public function test_reject_at_harvest_is_a_loss_and_capitalized_wages_are_not_subtracted_twice(): void
    {
        $employee = Party::create(['name' => 'Pekerja ladang', 'type' => 'employee', 'active' => true]);
        $this->tx('payroll', ['party_id' => $employee->id, 'amount' => '100000', 'payroll_allocation' => 'farm', 'farm_id' => $this->farmA]);
        $harvest = $this->tx('harvest', ['farm_id' => $this->farmA, 'items' => [
            ['product_grade_id' => $this->grade, 'quantity' => '8', 'price' => '10000', 'harvest_number' => 16],
            ['product_grade_id' => $this->grade, 'quantity' => '2', 'price' => '10000', 'harvest_number' => 16, 'disposition' => 'reject'],
        ], 'weights' => [['product_id' => $this->product->id, 'gross' => '10', 'tare' => '0']]], '2026-11-02');
        $filters = app(Reports::class)->filters([]);
        $data = app(FarmDashboard::class)->data($filters);
        $this->assertSame('0.00', $data['shared_wages']);
        $this->assertSame('20000.00', $data['totals']['loss']);
        $this->assertSame('-20000.00', $data['after_wages']);
        $this->tx('reversal', ['reference_id' => $harvest->id, 'notes' => 'Koreksi hasil sortir'], '2026-11-03');
        $corrected = app(FarmDashboard::class)->data($filters);
        $this->assertSame('0.00', $corrected['totals']['loss']);
        $this->assertSame('0.000', $corrected['totals']['harvest']);
        $this->assertSame('100000.00', $corrected['totals']['wip']);
        $this->assertSame(2, app(FarmDashboard::class)->harvests($filters)->count());
        $this->assertSame(1, app(FarmDashboard::class)->expenses($filters)->count());
    }

    public function test_purchase_accepts_manual_pick_and_invalid_numbers_leave_no_records(): void
    {
        $farmer = Party::create(['name' => 'Petani nomor panen', 'type' => 'farmer', 'active' => true]);
        $data = ['party_id' => $farmer->id, 'items' => [['product_grade_id' => $this->grade, 'quantity' => '2', 'price' => '10000', 'harvest_number' => 17, 'price_reason' => 'Harga kesepakatan']],
            'weights' => [['product_id' => $this->product->id, 'gross' => '2', 'tare' => '0']]];
        $doc = $this->tx('purchase', $data);
        $this->assertSame(17, (int) $doc->items->first()->harvest_number);
        $this->assertSame($farmer->id, $doc->items->first()->farmerCrop->party_id);
        $data['items'][0]['harvest_number'] = 65536;
        try {
            $this->tx('purchase', $data);
            $this->fail('An out-of-range number was accepted.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('form.items.0.harvest_number', $error->errors());
        }
        $this->assertDatabaseCount('documents', 1);
        $this->assertDatabaseCount('document_items', 1);
        $this->get(route('farms.dashboard', ['from' => '2026-11-28', 'to' => '2026-11-01']))->assertSessionHasErrors('to');
        $this->get(route('farms.dashboard', ['farm_id' => 999999]))->assertSessionHasErrors('farm_id');
        auth()->logout();
        $this->get(route('farms.dashboard'))->assertRedirect(route('login'));
    }

    public function test_changing_one_harvest_row_keeps_manual_numbers_on_other_rows(): void
    {
        $other = Product::create(['name' => 'Sayur lain', 'active' => true]);
        $grade = $other->grades()->create(['name' => 'A', 'active' => true]);
        Livewire::test(TransactionForm::class, ['type' => 'harvest'])
            ->set('form.harvest_tracking', 'number')->set('form.farm_id', $this->farmA)->set('form.items.0.harvest_number', 17)
            ->call('addItem')->set('form.items.1.product_grade_id', $grade->id)
            ->assertSet('form.items.0.harvest_number', 17)->assertSet('form.items.1.harvest_number', 1);
    }
}
