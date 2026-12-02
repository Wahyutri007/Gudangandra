<?php

namespace Tests\Feature;

use App\Livewire\EasyEntry;
use App\Models\Document;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Services\FarmDashboard;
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

class PayrollAllocationTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Party $employee;

    private int $cash;

    private int $farm;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-28 10:00', 'Asia/Jakarta'));
        $this->owner = User::factory()->create(['role' => 'owner', 'active' => true]);
        $this->actingAs($this->owner);
        $this->employee = Party::create(['type' => 'employee', 'name' => 'Pekerja lintas gudang dan ladang', 'active' => true]);
        $this->cash = DB::table('cash_accounts')->where('kind', 'cash')->value('id');
        $this->farm = DB::table('farms')->insertGetId(['name' => 'Kebun gaji A', 'active' => true]);
        $this->tx('opening', ['operational_date' => '2026-11-25', 'account_code' => 'CASH', 'amount' => '1000000']);
    }

    private function tx(string $type, array $data = []): Document
    {
        return app(Warehouse::class)->submit($this->owner, $type, $data + [
            'operational_date' => '2026-11-28', 'status' => 'final',
            'idempotency_key' => (string) Str::uuid(), 'party_id' => $this->employee->id,
            'cash_account_id' => $this->cash,
        ]);
    }

    private function rows(string $mode, string $from = '2026-11-26', string $to = '2026-11-28'): array
    {
        $reports = app(Reports::class);
        $rows = iterator_to_array($reports->exportRows($mode, $reports->filters(compact('from', 'to'))));
        $head = array_shift($rows);

        return array_map(fn ($row) => array_combine($head, $row), $rows);
    }

    public function test_three_allocations_use_the_same_cash_but_only_farm_borne_pay_enters_farm_costs(): void
    {
        $warehouse = $this->tx('payroll', ['amount' => '100000', 'paid' => '20000', 'payroll_allocation' => 'warehouse', 'farm_id' => $this->farm]);
        $supported = $this->tx('payroll', ['amount' => '60000', 'paid' => '10000', 'payroll_allocation' => 'farm_warehouse', 'farm_id' => $this->farm]);
        $own = $this->tx('payroll', ['amount' => '90000', 'paid' => '30000', 'payroll_allocation' => 'farm', 'farm_id' => $this->farm]);
        $this->assertNull($warehouse->crop_cycle_id);
        $this->assertNull($warehouse->payload['farm_id']);
        $this->assertNotNull($own->crop_cycle_id);
        $this->assertSame($own->crop_cycle_id, $supported->crop_cycle_id);
        $this->assertSame('160000.00', app(Ledger::class)->balance('OPEX'));
        $this->assertSame('90000.00', app(Ledger::class)->balance('FARM_WIP', cycle: $own->crop_cycle_id));
        $this->assertSame('940000.00', app(Ledger::class)->balance('CASH', cash: $this->cash));
        $this->assertSame('-190000.00', app(Ledger::class)->balance('AP_PAYROLL', $this->employee->id));
        $farm = collect(app(Reports::class)->farms(app(Reports::class)->filters([])))->firstWhere('farm', 'Kebun gaji A');
        $this->assertSame('90000.00', $farm['production']);
        $this->assertStringContainsString('Gaji karyawan: Rp 90.000,00', $farm['categories']);
    }

    public function test_farm_is_required_and_inactive_farms_and_unknown_allocations_are_rejected_atomically(): void
    {
        foreach ([
            ['payroll_allocation' => 'farm'],
            ['payroll_allocation' => 'farm_warehouse'],
            ['payroll_allocation' => 'other'],
            ['payroll_allocation' => 'farm', 'farm_id' => $this->farm],
        ] as $index => $input) {
            if ($index === 3) {
                DB::table('farms')->where('id', $this->farm)->update(['active' => false]);
            }
            try {
                $this->tx('payroll', $input + ['amount' => '50000']);
                $this->fail('Invalid payroll allocation was posted.');
            } catch (ValidationException $error) {
                $this->assertNotEmpty($error->errors());
            }
        }
        $this->assertDatabaseCount('documents', 1);
        $this->assertDatabaseCount('crop_cycles', 0);
        $this->assertSame('0.00', app(Ledger::class)->balance('AP_PAYROLL', $this->employee->id));
    }

    public function test_compact_form_preserves_allocation_in_drafts_and_clears_farm_when_returning_to_warehouse(): void
    {
        $component = Livewire::test(EasyEntry::class, ['type' => 'payroll'])
            ->call('chooseParty', $this->employee->id)
            ->assertSet('form.payroll_allocation', 'warehouse')
            ->assertSee('Gaji ladang — ditanggung gudang')
            ->assertDontSee('wire:model="form.cash_account_id"', false)
            ->set('form.payroll_allocation', 'farm')->set('form.amount', '75000')
            ->call('save', 'final')->assertHasErrors('form.farm_id')
            ->set('form.farm_id', $this->farm)->call('save', 'draft')->assertHasNoErrors();
        $draft = Document::where('type', 'payroll')->sole();
        Livewire::test(EasyEntry::class, ['type' => 'payroll', 'documentId' => $draft->id])
            ->assertSet('form.payroll_allocation', 'farm')->assertSet('form.farm_id', $this->farm)
            ->call('save', 'final')->assertHasNoErrors();
        $doc = $draft->fresh();
        $this->assertSame('farm', $doc->payload['payroll_allocation']);
        $this->assertSame('75000.00', app(Ledger::class)->balance('FARM_WIP'));
        Livewire::test(EasyEntry::class, ['type' => 'payroll'])
            ->set('form.payroll_allocation', 'farm')->set('form.farm_id', $this->farm)
            ->set('form.payroll_allocation', 'warehouse')->assertSet('form.farm_id', '');
        $this->get(route('documents.show', $doc))->assertOk()->assertSee('Kebun gaji A')->assertSee('Ditanggung ladang');
        $this->get(route('documents.print', $doc))->assertOk()->assertSee('Kebun gaji A')->assertSee('Ditanggung ladang');
    }

    public function test_reports_split_workplaces_and_trace_later_payment_to_original_cost_bearer(): void
    {
        $this->tx('payroll', ['operational_date' => '2026-11-26', 'amount' => '100000', 'payroll_allocation' => 'warehouse']);
        $this->tx('payroll', ['operational_date' => '2026-11-26', 'amount' => '60000', 'payroll_allocation' => 'farm_warehouse', 'farm_id' => $this->farm]);
        $this->tx('payroll', ['operational_date' => '2026-11-27', 'amount' => '90000', 'paid' => '10000', 'payroll_allocation' => 'farm', 'farm_id' => $this->farm]);
        $this->tx('payroll_payment', ['amount' => '180000']);
        $warehouseRows = collect($this->rows('payroll_warehouse'))->keyBy('Tempat bekerja');
        $warehouse = $warehouseRows['Gudang'];
        $farm = collect($this->rows('payroll_farm'))->keyBy('Penanggung biaya');
        $this->assertSame('100000.00', $warehouse['Gaji dicatat']);
        $this->assertSame('100000.00', $warehouse['Dibayar']);
        $this->assertSame('0.00', $warehouse['Belum diambil']);
        $this->assertSame('60000.00', $warehouseRows['Kebun gaji A']['Dibayar']);
        $this->assertSame('30000.00', $farm['Ladang sendiri']['Dibayar']);
        $this->assertSame('60000.00', $farm['Ladang sendiri']['Belum diambil']);
        $next = collect($this->rows('payroll_farm', '2026-11-28'))->keyBy('Penanggung biaya');
        $this->assertSame('80000.00', $next['Ladang sendiri']['Saldo awal']);
        $this->assertSame('0.00', $next['Ladang sendiri']['Gaji dicatat']);
        $this->assertSame('20000.00', $next['Ladang sendiri']['Dibayar']);
        $this->assertSame('160000.00', app(Ledger::class)->balance('OPEX'));
        $this->assertSame('90000.00', app(Ledger::class)->balance('FARM_WIP'));
        $this->get(route('reports', ['mode' => 'payroll_farm']))->assertOk()->assertSee('Gaji ladang')->assertSee('Kebun gaji A');
        $response = $this->get(route('reports.export', ['format' => 'csv', 'mode' => 'payroll_farm']))->assertOk();
        $this->assertStringContainsString('Penanggung biaya', $response->streamedContent());
    }

    public function test_historical_reports_and_reversals_keep_original_classification_and_do_not_invent_legacy_farms(): void
    {
        $old = $this->tx('payroll', ['operational_date' => '2026-11-26', 'amount' => '20000']);
        $own = $this->tx('payroll', ['operational_date' => '2026-11-26', 'amount' => '100000', 'paid' => '10000', 'payroll_allocation' => 'farm', 'farm_id' => $this->farm]);
        $pay = $this->tx('payroll_payment', ['operational_date' => '2026-11-27', 'amount' => '50000']);
        $this->tx('reversal', ['reference_id' => $pay->id, 'notes' => 'Koreksi pengambilan']);
        $farm = $this->rows('payroll_farm', '2026-11-26', '2026-11-27')[0];
        $this->assertSame('40000.00', $farm['Dibayar']);
        $this->assertSame('60000.00', $farm['Belum diambil']);
        $today = $this->rows('payroll_farm')[0];
        $this->assertSame('10000.00', $today['Dibayar']);
        $this->assertSame('90000.00', $today['Belum diambil']);
        // A payroll with allocation never had its cost classification inferred from a later payment.
        $this->assertSame('farm', $own->fresh()->payload['payroll_allocation']);
        $legacy = $this->rows('payroll_warehouse')[0];
        $this->assertSame('Sebelum pemisahan', $legacy['Penanggung biaya']);
        $this->assertSame('Belum dipisahkan', $legacy['Tempat bekerja']);
        $this->assertSame('20000.00', $legacy['Belum diambil']);
        $extra = $this->tx('payroll', ['amount' => '40000', 'paid' => '5000', 'payroll_allocation' => 'farm', 'farm_id' => $this->farm]);
        $this->tx('reversal', ['reference_id' => $extra->id, 'notes' => 'Koreksi gaji ladang']);
        $row = $this->rows('payroll_farm')[0];
        $this->assertSame('100000.00', $row['Gaji dicatat']);
        $this->assertSame('10000.00', $row['Dibayar']);
        $this->assertSame('90000.00', $row['Belum diambil']);
        $before = $this->rows('payroll_farm', '2026-11-26', '2026-11-26')[0];
        $this->assertSame('90000.00', $before['Belum diambil']);
    }

    public function test_farm_wage_loan_deduction_and_later_withdrawal_do_not_book_the_cost_twice(): void
    {
        $this->tx('employee_advance', ['amount' => '20000']);
        $key = (string) Str::uuid();
        $component = Livewire::test(EasyEntry::class, ['type' => 'payroll'])
            ->call('chooseParty', $this->employee->id)
            ->set('form.idempotency_key', $key)
            ->set('form.payroll_allocation', 'farm')->set('form.farm_id', $this->farm)
            ->set('form.amount', '100000')->set('form.deduction', '10000')
            ->set('paymentChoice', 'part')->set('form.paid', '25000')
            ->call('save', 'final')->assertHasNoErrors()
            ->call('save', 'final')->assertHasNoErrors();
        Livewire::test(EasyEntry::class, ['type' => 'payroll_payment'])
            ->call('chooseParty', $this->employee->id)->assertSet('form.amount', '65000.00')
            ->call('save', 'final')->assertHasNoErrors();
        $row = $this->rows('payroll_farm')[0];
        $this->assertSame('100000.00', $row['Gaji dicatat']);
        $this->assertSame('90000.00', $row['Dibayar']);
        $this->assertSame('10000.00', $row['Potongan kasbon']);
        $this->assertSame('0.00', $row['Belum diambil']);
        $this->assertSame('100000.00', app(Ledger::class)->balance('FARM_WIP'));
        $this->assertSame('0.00', app(Ledger::class)->balance('OPEX'));
        $this->assertSame('10000.00', app(Ledger::class)->balance('AR_EMPLOYEE', $this->employee->id));
        $this->assertSame('890000.00', app(Ledger::class)->balance('CASH', cash: $this->cash));
        $this->assertDatabaseCount('crop_cycles', 1);
        $this->assertSame(1, Document::where('idempotency_key', $key)->count());
    }

    public function test_payroll_pagination_summaries_and_exports_include_all_filtered_employees(): void
    {
        for ($index = 1; $index <= 31; $index++) {
            $employee = Party::create(['type' => 'employee', 'name' => sprintf('Pekerja %02d', $index), 'active' => true]);
            $this->tx('payroll', ['party_id' => $employee->id, 'amount' => '1000', 'payroll_allocation' => 'warehouse']);
        }
        $this->get(route('reports', ['mode' => 'payroll_warehouse', 'page' => 2]))->assertOk()
            ->assertViewHas('rows', fn ($rows) => $rows->total() === 31 && count($rows) === 1)
            ->assertViewHas('payrollSummary', fn ($summary) => $summary['accrued'] === '31000.00' && $summary['due'] === '31000.00');
        $this->assertCount(31, $this->rows('payroll_warehouse'));
        $this->get(route('reports', ['mode' => 'payroll_warehouse', 'q' => 'Pekerja 31']))->assertOk()
            ->assertViewHas('rows', fn ($rows) => $rows->total() === 1);
        foreach (['xlsx', 'pdf'] as $format) {
            $this->get(route('reports.export', ['format' => $format, 'mode' => 'payroll_warehouse']))->assertOk();
        }
    }

    public function test_classified_warehouse_wages_are_not_subtracted_again_from_the_farm_dashboard(): void
    {
        $this->tx('payroll', ['amount' => '100000', 'payroll_allocation' => 'warehouse']);
        $this->tx('payroll', ['amount' => '60000', 'payroll_allocation' => 'farm_warehouse', 'farm_id' => $this->farm]);
        $this->tx('payroll', ['amount' => '90000', 'payroll_allocation' => 'farm', 'farm_id' => $this->farm]);
        $data = app(FarmDashboard::class)->data(app(Reports::class)->filters([]));
        $this->assertSame('90000.00', $data['totals']['production']);
        $this->assertSame('0.00', $data['shared_wages']);
        $this->assertSame('0.00', $data['after_wages']);
    }

    public function test_farm_wages_flow_into_harvest_cost_once_and_cannot_be_reversed_after_consumption(): void
    {
        $salary = $this->tx('payroll', ['amount' => '100000', 'payroll_allocation' => 'farm', 'farm_id' => $this->farm]);
        $product = Product::create(['name' => 'Tomat biaya gaji', 'active' => true]);
        $grade = $product->grades()->create(['name' => 'A', 'active' => true]);
        $this->tx('harvest', ['farm_id' => $this->farm,
            'items' => [['product_grade_id' => $grade->id, 'quantity' => '10', 'price' => '10000', 'harvest_number' => 1]],
            'weights' => [['product_id' => $product->id, 'gross' => '10', 'tare' => '0']],
        ]);
        $this->assertSame('100000.00', app(Ledger::class)->balance('INVENTORY'));
        $this->assertSame('0.00', app(Ledger::class)->balance('FARM_WIP'));
        $this->assertSame('0.00', app(Ledger::class)->balance('OPEX'));
        $farm = collect(app(Reports::class)->farms(app(Reports::class)->filters([])))->firstWhere('farm', 'Kebun gaji A');
        $this->assertSame('100000.00', $farm['production']);
        $this->assertSame('100000.00', $farm['transferred']);
        $this->assertSame('0.00', $farm['wip']);
        $count = Document::count();
        try {
            $this->tx('reversal', ['reference_id' => $salary->id, 'notes' => 'Koreksi gaji yang sudah dipakai']);
            $this->fail('Consumed salary must not be reversed.');
        } catch (ValidationException $error) {
            $this->assertNotEmpty($error->errors());
        }
        $this->assertSame($count, Document::count());
        $this->assertSame('final', $salary->fresh()->status);
        $this->tx('payroll_payment', ['amount' => '100000']);
        $this->assertSame('0.00', $this->rows('payroll_farm')[0]['Belum diambil']);
    }
}
