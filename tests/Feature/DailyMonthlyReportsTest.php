<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Party;
use App\Models\User;
use App\Services\Reports;
use App\Services\Warehouse;
use App\Support\Decimal;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class DailyMonthlyReportsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private int $cash;

    private int $expenseCategory;

    private int $farm;

    private Party $employee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-28 10:00', 'Asia/Jakarta'));
        $this->owner = User::factory()->create(['role' => 'owner', 'active' => true]);
        $this->actingAs($this->owner);
        $this->cash = DB::table('cash_accounts')->where('kind', 'cash')->value('id');
        $this->expenseCategory = DB::table('categories')->insertGetId(['type' => 'expense', 'name' => 'Kebutuhan gudang harian', 'active' => true]);
        $this->farm = DB::table('farms')->insertGetId(['name' => 'Kebun laporan harian', 'active' => true]);
        $this->employee = Party::create(['name' => 'Pekerja laporan', 'type' => 'employee', 'active' => true]);
        $this->tx('opening', '2026-11-01', ['account_code' => 'CASH', 'amount' => '1000000']);
    }

    private function tx(string $type, string $date, array $data): Document
    {
        return app(Warehouse::class)->submit($this->owner, $type, $data + [
            'operational_date' => $date, 'status' => 'final', 'cash_account_id' => $this->cash, 'idempotency_key' => (string) Str::uuid(),
        ]);
    }

    public function test_explicit_daily_and_monthly_periods_override_stale_date_fields_consistently(): void
    {
        $reports = app(Reports::class);
        $day = $reports->filters(['period' => 'day', 'day' => '2026-11-26', 'month' => '2026-10', 'year' => 2025]);
        $this->assertSame('2026-11-26', $day['from']);
        $this->assertSame('2026-11-26', $day['to']);
        $month = $reports->filters(['period' => 'month', 'month' => '2024-02', 'day' => '2026-11-26']);
        $this->assertSame('2024-02-01', $month['from']);
        $this->assertSame('2024-02-29', $month['to']);
        $range = $reports->filters(['period' => 'range', 'from' => '2026-11-26', 'to' => '2026-11-28', 'month' => '2024-02']);
        $this->assertSame('2026-11-26', $range['from']);
        $this->assertSame('2026-11-28', $range['to']);
    }

    public function test_all_report_modes_offer_daily_and_monthly_filters_and_exports_keep_the_same_period(): void
    {
        foreach (['financial', 'operations', 'transactions', 'stock', 'items', 'sorting', 'loss', 'farms', 'harvests', 'payroll_warehouse', 'payroll_farm'] as $mode) {
            $this->get(route('reports', ['mode' => $mode, 'period' => 'day', 'day' => '2026-11-26']))->assertOk()
                ->assertSee('Harian')->assertSee('Bulanan')
                ->assertViewHas('f', fn ($f) => $f['from'] === '2026-11-26' && $f['to'] === '2026-11-26');
            $response = $this->get(route('reports.export', ['mode' => $mode, 'format' => 'csv', 'period' => 'month', 'month' => '2026-11']))->assertOk();
            $this->assertStringContainsString('2026-11-01 s.d. 2026-11-30', $response->streamedContent());
        }
        $this->get(route('reports'))->assertOk()
            ->assertViewHas('f', fn ($f) => $f['from'] === '2026-11-28' && $f['to'] === '2026-11-28');
    }

    public function test_warehouse_operating_costs_are_separate_from_farm_costs_and_include_salary_once_and_signed_corrections(): void
    {
        $this->tx('expense', '2026-11-26', ['amount' => '10000', 'category_id' => $this->expenseCategory]);
        $farmCategory = DB::table('categories')->where('type', 'farm_expense')->value('id');
        $this->tx('farm_expense', '2026-11-26', ['amount' => '20000', 'farm_id' => $this->farm, 'category_id' => $farmCategory]);
        $this->tx('payroll', '2026-11-26', ['amount' => '30000', 'party_id' => $this->employee->id, 'payroll_allocation' => 'warehouse']);
        $this->tx('payroll', '2026-11-26', ['amount' => '40000', 'party_id' => $this->employee->id, 'payroll_allocation' => 'farm', 'farm_id' => $this->farm]);
        $expense = $this->tx('expense', '2026-11-27', ['amount' => '11000', 'category_id' => $this->expenseCategory]);
        $this->tx('expense', '2026-11-28', ['amount' => '12000', 'category_id' => $this->expenseCategory]);
        $this->tx('reversal', '2026-11-28', ['reference_id' => $expense->id, 'notes' => 'Koreksi biaya']);
        $reports = app(Reports::class);
        $f = $reports->filters(['period' => 'month', 'month' => '2026-11']);
        $rows = iterator_to_array($reports->exportRows('operations', $f));
        $head = array_shift($rows);
        $this->assertContains('Biaya (Rp)', $head);
        $this->assertCount(5, $rows);
        $this->assertSame('52000.00', Decimal::sum(array_column($rows, 5)));
        $this->get(route('reports', ['mode' => 'operations', 'period' => 'day', 'day' => '2026-11-28']))->assertOk()
            ->assertViewHas('operatingTotal', '1000.00');
        $farm = collect($reports->farms($f))->firstWhere('farm', 'Kebun laporan harian');
        $this->assertSame('60000.00', $farm['production']);
        $corrections = iterator_to_array($reports->exportRows('operations', array_replace($f, ['q' => 'Koreksi biaya'])));
        $this->assertCount(2, $corrections);
        $this->assertSame('Koreksi biaya', $corrections[1][6]);
    }

    public function test_closing_a_day_opens_its_report_and_history_links_keep_the_exact_day(): void
    {
        $this->post(route('closings.store'), ['date' => '2026-11-26'])
            ->assertRedirect(route('reports', ['mode' => 'financial', 'period' => 'day', 'day' => '2026-11-26']));
        $this->get(route('closings'))->assertOk()
            ->assertSee(route('reports', ['mode' => 'financial', 'period' => 'day', 'day' => '2026-11-26']))
            ->assertSee(route('reports', ['mode' => 'farms', 'period' => 'day', 'day' => '2026-11-26']));
        $snapshot = DB::table('daily_closings')->where('operational_date', '2026-11-26')->value('summary');
        $this->get(route('reports', ['period' => 'month', 'month' => '2026-11']))->assertOk();
        $this->assertSame($snapshot, DB::table('daily_closings')->where('operational_date', '2026-11-26')->value('summary'));
    }

    public function test_farm_salary_filter_only_includes_the_selected_farm_for_the_same_employee(): void
    {
        $other = DB::table('farms')->insertGetId(['name' => 'Kebun lain laporan', 'active' => true]);
        foreach ([$this->farm => '40000', $other => '60000'] as $farm => $amount) {
            $this->tx('payroll', '2026-11-28', ['amount' => $amount, 'party_id' => $this->employee->id, 'payroll_allocation' => 'farm', 'farm_id' => $farm]);
        }
        $f = app(Reports::class)->filters(['period' => 'day', 'day' => '2026-11-28', 'farm_id' => $this->farm]);
        $rows = iterator_to_array(app(Reports::class)->exportRows('payroll_farm', $f));
        $this->assertCount(2, $rows);
        $this->assertSame('Kebun laporan harian', $rows[1][1]);
        $this->assertSame('40000.00', $rows[1][7]);
    }
}
