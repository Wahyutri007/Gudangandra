<?php

namespace Tests\Feature;

use App\Livewire\TransactionForm;
use App\Models\Document;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Services\Ledger;
use App\Services\Reports;
use App\Services\Warehouse;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class FarmCostsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private int $cash;

    private int $farmA;

    private int $farmB;

    private int $seeds;

    private int $fertilizer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-28 10:00', 'Asia/Jakarta'));
        $this->owner = User::factory()->create(['role' => 'owner', 'active' => true]);
        $this->actingAs($this->owner);
        $this->cash = DB::table('cash_accounts')->where('active', true)->value('id');
        $this->farmA = DB::table('farms')->insertGetId(['name' => 'Kebun A', 'active' => true]);
        $this->farmB = DB::table('farms')->insertGetId(['name' => 'Kebun B', 'active' => true]);
        $this->seeds = DB::table('categories')->insertGetId(['type' => 'farm_expense', 'name' => 'Benih khusus', 'active' => true]);
        $this->fertilizer = DB::table('categories')->insertGetId(['type' => 'farm_expense', 'name' => 'Pupuk khusus', 'active' => true]);
        $this->tx('opening', ['account_code' => 'CASH', 'amount' => '5000000']);
    }

    private function tx(string $type, array $data): Document
    {
        return app(Warehouse::class)->submit($this->owner, $type, $data + [
            'operational_date' => '2026-11-28', 'status' => 'final', 'cash_account_id' => $this->cash,
            'idempotency_key' => (string) Str::uuid(),
        ]);
    }

    public function test_expenses_are_saved_per_farm_and_category_without_selecting_a_season(): void
    {
        $expense = $this->tx('farm_expense', ['farm_id' => $this->farmA, 'category_id' => $this->seeds, 'amount' => '200000']);
        $this->tx('farm_expense', ['farm_id' => $this->farmB, 'category_id' => $this->fertilizer, 'amount' => '350000']);
        $this->assertSame($this->farmA, (int) DB::table('crop_cycles')->where('id', $expense->crop_cycle_id)->value('farm_id'));
        $rows = collect(app(Reports::class)->farms(app(Reports::class)->filters([])))->keyBy('farm');
        $this->assertSame('200000.00', $rows['Kebun A']['production']);
        $this->assertSame('350000.00', $rows['Kebun B']['production']);
        $this->assertStringContainsString('Benih khusus', $rows['Kebun A']['categories']);
        $this->get(route('reports', ['mode' => 'farms']))->assertOk()
            ->assertSee('Rekap per ladang')->assertSee('Biaya ladang periode')
            ->assertSee('Rp 200.000,00')->assertSee('Rp 350.000,00')
            ->assertDontSee('Laba bersih');
    }

    public function test_shared_employee_wages_are_recorded_once_and_not_added_to_each_farm(): void
    {
        foreach ([$this->farmA, $this->farmB] as $farm) {
            $this->tx('farm_expense', ['farm_id' => $farm, 'category_id' => $this->seeds, 'amount' => '100000']);
        }
        $employee = Party::create(['name' => 'Karyawan lintas ladang', 'type' => 'employee', 'active' => true]);
        $this->tx('payroll', ['party_id' => $employee->id, 'amount' => '1500000', 'paid' => '0', 'deduction' => '0']);
        $this->assertSame('1500000.00', app(Ledger::class)->balance('OPEX'));
        $this->assertSame('200000.00', app(Ledger::class)->balance('FARM_WIP'));
        $this->assertSame(1, Document::where('type', 'payroll')->count());
        $this->assertSame('-1500000.00', app(Ledger::class)->balance('AP_PAYROLL', $employee->id));
    }

    public function test_wage_categories_are_rejected_for_farm_expenses(): void
    {
        $wage = DB::table('categories')->insertGetId(['type' => 'farm_expense', 'name' => 'Upah pekerja', 'active' => true]);
        try {
            $this->tx('farm_expense', ['farm_id' => $this->farmA, 'category_id' => $wage, 'amount' => '100000']);
            $this->fail('Wages were assigned to an individual farm.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('gaji', implode(' ', $e->validator->errors()->all()));
        }
        $this->assertDatabaseCount('documents', 1);
    }

    public function test_harvest_uses_old_cost_balances_of_the_same_farm_and_report_groups_them(): void
    {
        $legacyCategory = DB::table('categories')->insertGetId(['type' => 'expense', 'name' => 'Pupuk lama', 'active' => true]);
        foreach (['Lama 1', 'Lama 2'] as $name) {
            $cycle = DB::table('crop_cycles')->insertGetId(['farm_id' => $this->farmA, 'name' => $name, 'started_on' => '2026-10-01', 'active' => true]);
            $this->tx('farm_expense', ['crop_cycle_id' => $cycle, 'category_id' => $legacyCategory, 'amount' => '100000']);
            DB::table('crop_cycles')->where('id', $cycle)->update(['active' => false]);
        }
        $this->tx('farm_expense', ['farm_id' => $this->farmB, 'category_id' => $this->fertilizer, 'amount' => '300000']);
        $product = Product::create(['name' => 'Tomat ladang', 'active' => true]);
        $grade = $product->grades()->create(['name' => 'A', 'active' => true]);
        $harvest = $this->tx('harvest', ['farm_id' => $this->farmA,
            'items' => [['product_grade_id' => $grade->id, 'quantity' => '30', 'price' => '5000']],
            'weights' => [['product_id' => $product->id, 'gross' => '30', 'tare' => '0']],
        ]);
        $rows = collect(app(Reports::class)->farms(app(Reports::class)->filters([])))->keyBy('farm');
        $this->assertSame('50000.00', $rows['Kebun A']['wip']);
        $this->assertSame('300000.00', $rows['Kebun B']['wip']);
        $this->assertSame('30.000', $rows['Kebun A']['harvest']);
        $this->assertSame('150000.00', $harvest->total);
        $this->assertCount(1, $rows->where('farm', 'Kebun A'));
    }

    public function test_form_and_navigation_use_farms_and_nonwage_categories_without_seasons(): void
    {
        Livewire::test(TransactionForm::class, ['type' => 'farm_expense'])
            ->assertSee('Pilih ladang')->assertSee('Benih khusus')->assertDontSee('Pilih musim')
            ->assertSee('Simpan biaya')->assertDontSee('Simpan sementara')
            ->set('form.farm_id', $this->farmA)->set('form.category_id', $this->seeds)->set('form.amount', '125000')
            ->call('save', 'final')->assertHasNoErrors()->assertRedirect();
        $this->get(route('transactions.create', 'farm_expense'))->assertOk()->assertDontSee('Musim tanam');
        $this->get(route('master.index', 'cycles'))->assertRedirect(route('master.index', 'farms'));
        $this->get(route('transactions.create', 'harvest'))->assertOk()->assertSee('Pilih ladang')->assertDontSee('Pilih musim');
    }

    public function test_harvest_cannot_borrow_production_costs_from_another_farm(): void
    {
        $this->tx('farm_expense', ['farm_id' => $this->farmB, 'category_id' => $this->seeds, 'amount' => '300000']);
        $product = Product::create(['name' => 'Panen terpisah', 'active' => true]);
        $grade = $product->grades()->create(['name' => 'A', 'active' => true]);
        try {
            $this->tx('harvest', ['farm_id' => $this->farmA,
                'items' => [['product_grade_id' => $grade->id, 'quantity' => '10', 'price' => '5000']],
                'weights' => [['product_id' => $product->id, 'gross' => '10', 'tare' => '0']],
            ]);
            $this->fail('Another farm funded this harvest.');
        } catch (ValidationException $error) {
            $this->assertStringContainsString('ladang ini', implode(' ', $error->errors()['transaction']));
        }
        $this->assertDatabaseCount('inventory_lots', 0);
        $this->assertDatabaseCount('documents', 2);
    }

    public function test_reversed_farm_expenses_are_subtracted_from_category_totals_and_balance(): void
    {
        $expense = $this->tx('farm_expense', ['farm_id' => $this->farmA, 'category_id' => $this->seeds, 'amount' => '200000']);
        $this->get(route('documents.show', $expense))->assertOk()->assertSee('Kebun A')->assertSee('Benih khusus');
        $this->get(route('documents.print', $expense))->assertOk()->assertSee('Kebun A')->assertSee('Benih khusus');
        $this->tx('reversal', ['reference_id' => $expense->id, 'notes' => 'Koreksi biaya salah']);
        $row = collect(app(Reports::class)->farms(app(Reports::class)->filters([])))->firstWhere('farm', 'Kebun A');
        $this->assertSame('0.00', $row['production']);
        $this->assertSame('0.00', $row['wip']);
        $this->assertSame('', $row['categories']);
    }
}
