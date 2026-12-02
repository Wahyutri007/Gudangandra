<?php

namespace Tests\Feature;

use App\Livewire\TransactionForm;
use App\Models\Document;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Services\FarmCosts;
use App\Services\FarmDashboard;
use App\Services\FarmPeriods;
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

class FarmPeriodsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Product $tomato;

    private Product $chili;

    private int $tomatoGrade;

    private int $chiliGrade;

    private int $farmA;

    private int $farmB;

    private int $cash;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-28 10:00', 'Asia/Jakarta'));
        $this->owner = User::factory()->create(['role' => 'owner', 'active' => true]);
        $this->actingAs($this->owner);
        $this->tomato = Product::create(['name' => 'Tomat periode', 'active' => true]);
        $this->chili = Product::create(['name' => 'Cabai periode', 'active' => true]);
        $this->tomatoGrade = $this->tomato->grades()->create(['name' => 'A', 'active' => true])->id;
        $this->chiliGrade = $this->chili->grades()->create(['name' => 'A', 'active' => true])->id;
        foreach (['Kebun periode A' => $this->tomato->id, 'Kebun periode B' => $this->chili->id] as $name => $product) {
            $this->post(route('master.save', 'farms'), ['name' => $name, 'plants_present' => '1', 'started_on' => '2026-11-01', 'product_ids' => [$product]])->assertRedirect();
        }
        $this->farmA = DB::table('farms')->where('name', 'Kebun periode A')->value('id');
        $this->farmB = DB::table('farms')->where('name', 'Kebun periode B')->value('id');
        $this->cash = DB::table('cash_accounts')->where('active', true)->value('id');
        $this->tx('opening', ['account_code' => 'CASH', 'amount' => '1000000']);
    }

    private function tx(string $type, array $data, string $date = '2026-11-01'): Document
    {
        return app(Warehouse::class)->submit($this->owner, $type, $data + ['operational_date' => $date, 'status' => 'final',
            'cash_account_id' => $this->cash, 'idempotency_key' => (string) Str::uuid()]);
    }

    private function expense(int $farm, string $amount, string $date = '2026-11-01'): Document
    {
        return $this->tx('farm_expense', ['farm_id' => $farm, 'amount' => $amount, 'category_id' => DB::table('categories')->where('type', 'farm_expense')->value('id')], $date);
    }

    private function harvest(int $farm, int $grade, int $product, string $qty, int $number, string $date): Document
    {
        return $this->tx('harvest', ['farm_id' => $farm, 'items' => [['product_grade_id' => $grade, 'quantity' => $qty, 'price' => '1000', 'harvest_number' => $number]],
            'weights' => [['product_id' => $product, 'gross' => $qty, 'tare' => '0']]], $date);
    }

    public function test_harvest_dropdown_and_weighing_only_offer_planted_products_and_clear_old_choices(): void
    {
        Livewire::test(TransactionForm::class, ['type' => 'harvest'])->set('form.farm_id', $this->farmA)
            ->assertSee('Tomat periode')->assertDontSee('Cabai periode')
            ->assertSet('form.items.0.product_grade_id', $this->tomatoGrade)->assertSet('form.weights.0.product_id', $this->tomato->id)
            ->set('form.items.0.quantity', '20')->set('form.weights.0.gross', '20')
            ->set('form.farm_id', $this->farmB)->assertDontSee('Tomat periode')->assertSee('Cabai periode')
            ->assertSet('form.items.0.product_grade_id', $this->chiliGrade)->assertSet('form.weights.0.product_id', $this->chili->id)
            ->assertSet('form.items.0.quantity', '')->assertSet('form.weights.0.gross', '');
    }

    public function test_server_rejects_unplanted_products_even_when_the_request_is_forged(): void
    {
        $this->expense($this->farmA, '100000');
        $count = Document::count();
        try {
            $this->harvest($this->farmA, $this->chiliGrade, $this->chili->id, '10', 1, '2026-11-02');
            $this->fail('Unplanted crop was accepted.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('form.items.0.product_grade_id', $error->errors());
        }
        $this->assertSame($count, Document::count());
        $this->assertDatabaseCount('inventory_lots', 0);
    }

    public function test_close_replant_and_period_report_keep_costs_crops_and_harvest_numbers_separate(): void
    {
        $service = app(FarmPeriods::class);
        $old = $service->current($this->farmA);
        $this->assertNotNull($old);
        $this->expense($this->farmA, '100000');
        $this->harvest($this->farmA, $this->tomatoGrade, $this->tomato->id, '20', 15, '2026-11-02');
        $cashBefore = app(Ledger::class)->balance('CASH');
        $service->close($this->owner, $this->farmA, $old->id, '2026-11-03');
        $service->close($this->owner, $this->farmA, $old->id, '2026-11-03');
        $this->assertDatabaseHas('farm_periods', ['id' => $old->id, 'ended_on' => '2026-11-03']);
        $this->assertSame('0.00', app(Ledger::class)->balance('FARM_WIP'));
        $this->assertSame('80000.00', app(Ledger::class)->balance('LOSS'));
        $this->assertSame($cashBefore, app(Ledger::class)->balance('CASH'));
        $this->assertSame(1, Document::where('type', 'farm_close')->count());
        $new = $service->start($this->owner, $this->farmA, '2026-11-04', [$this->chili->id]);
        $this->assertSame(2, (int) $new->number);
        $this->assertSame(1, app(FarmCosts::class)->nextHarvest($this->farmA, $this->chili->id));
        $this->assertSame(1, app(FarmCosts::class)->nextHarvest($this->farmA, $this->tomato->id));
        $this->expense($this->farmA, '40000', '2026-11-04');
        $this->harvest($this->farmA, $this->chiliGrade, $this->chili->id, '1', 1, '2026-11-04');
        $buyer = Party::create(['name' => 'Pembeli hasil lama', 'type' => 'customer', 'active' => true]);
        $this->tx('sale', ['party_id' => $buyer->id, 'items' => [['product_grade_id' => $this->tomatoGrade, 'quantity' => '5', 'price' => '2000', 'price_reason' => 'Harga hasil lama']]], '2026-11-05');
        $filters = app(Reports::class)->filters(['farm_period_id' => $old->id, 'from' => '2026-11-01', 'to' => '2026-11-05']);
        $data = app(FarmDashboard::class)->data($filters);
        $this->assertSame('100000.00', $data['totals']['production']);
        $this->assertSame('10000.00', $data['totals']['revenue']);
        $this->assertSame('-75000.00', $data['totals']['profit']);
        $this->assertStringContainsString('Tomat periode', $data['rows'][0]['plants']);
        $this->assertStringNotContainsString('Cabai periode', $data['rows'][0]['plants']);
        $newData = app(FarmDashboard::class)->data(app(Reports::class)->filters(['farm_period_id' => $new->id]));
        $this->assertSame('40000.00', $newData['totals']['production']);
        $this->assertSame('39000.00', $newData['totals']['wip']);
        $this->get(route('farms.dashboard', ['farm_period_id' => $old->id]))->assertOk()->assertSee('Periode 1')->assertSee('3 hari');
        $this->get(route('reports', ['mode' => 'farms', 'farm_period_id' => $old->id]))->assertOk()
            ->assertSee('name="farm_period_id" value="'.$old->id.'"', false);
        $this->get(route('reports.export', ['format' => 'csv', 'mode' => 'farms'] + $filters))->assertOk();
    }

    public function test_active_period_cannot_overlap_or_change_its_plants_after_posting(): void
    {
        $this->expense($this->farmA, '100000');
        $this->post(route('master.save', ['farms', $this->farmA]), ['name' => 'Kebun periode A', 'plants_present' => 1, 'product_ids' => [$this->chili->id]])->assertSessionHasErrors('product_ids');
        $this->post(route('farms.periods.start', $this->farmA), ['started_on' => '2026-11-02', 'product_ids' => [$this->chili->id]])->assertSessionHasErrors('started_on');
        $cashier = User::factory()->create(['role' => 'cashier', 'active' => true]);
        $this->actingAs($cashier)->post(route('farms.periods.close', [$this->farmA, app(FarmPeriods::class)->current($this->farmA)->id]), ['ended_on' => '2026-11-02'])->assertForbidden();
        $this->assertDatabaseHas('farm_period_products', ['farm_period_id' => app(FarmPeriods::class)->current($this->farmA)->id, 'product_id' => $this->tomato->id]);
    }

    public function test_stale_closure_and_wrong_period_filter_cannot_change_or_mix_records(): void
    {
        $this->expense($this->farmA, '100000');
        $period = app(FarmPeriods::class)->current($this->farmA);
        $this->post(route('farms.periods.close', [$this->farmA, $period->id]), ['ended_on' => '2026-11-28', 'expected_wip' => '999'])->assertSessionHasErrors('ended_on');
        $this->assertDatabaseHas('farm_periods', ['id' => $period->id, 'ended_on' => null]);
        $this->assertSame(0, Document::where('type', 'farm_close')->count());
        $this->get(route('farms.dashboard', ['farm_id' => $this->farmB, 'farm_period_id' => $period->id]))->assertSessionHasErrors('farm_period_id');
    }

    public function test_legacy_period_without_plants_can_be_completed_without_losing_cost_or_existing_harvest(): void
    {
        $this->expense($this->farmA, '100000');
        $this->harvest($this->farmA, $this->tomatoGrade, $this->tomato->id, '10', 1, '2026-11-02');
        $period = app(FarmPeriods::class)->current($this->farmA);
        DB::table('farm_period_products')->where('farm_period_id', $period->id)->delete();
        DB::table('farm_products')->where('farm_id', $this->farmA)->delete();
        $this->get(route('master.edit', ['farms', $this->farmA]))->assertOk()->assertSee('name="product_ids[]"', false);
        $data = ['name' => 'Kebun periode A', 'plants_present' => 1, 'product_ids' => [$this->chili->id]];
        $this->post(route('master.save', ['farms', $this->farmA]), $data)->assertSessionHasErrors('product_ids');
        $data['product_ids'][] = $this->tomato->id;
        $this->post(route('master.save', ['farms', $this->farmA]), $data)->assertSessionHasNoErrors()->assertRedirect();
        $this->harvest($this->farmA, $this->tomatoGrade, $this->tomato->id, '10', 2, '2026-11-03');
        $this->assertSame('80000.00', app(Ledger::class)->balance('FARM_WIP'));
        $this->assertSame(0, Document::where('type', 'farm_close')->count());
    }

    public function test_first_period_adopts_existing_cost_pools_when_plants_are_filled_later(): void
    {
        $farm = DB::table('farms')->insertGetId(['name' => 'Ladang biaya lama', 'active' => true]);
        $expense = $this->expense($farm, '100000');
        $this->post(route('master.save', ['farms', $farm]), ['name' => 'Ladang biaya lama', 'plants_present' => 1,
            'started_on' => '2026-11-20', 'product_ids' => [$this->tomato->id]])->assertSessionHasNoErrors()->assertRedirect();
        $period = app(FarmPeriods::class)->current($farm);
        $this->assertDatabaseHas('crop_cycles', ['id' => $expense->crop_cycle_id, 'farm_period_id' => $period->id]);
        $this->assertSame('2026-11-01', $period->started_on);
        $this->harvest($farm, $this->tomatoGrade, $this->tomato->id, '10', 1, '2026-11-21');
        $totals = app(FarmDashboard::class)->data(app(Reports::class)->filters(['farm_period_id' => $period->id]))['totals'];
        $this->assertSame('100000.00', $totals['production']);
        $this->assertSame('90000.00', $totals['wip']);
    }

    public function test_internal_period_closure_cannot_be_opened_as_a_generic_transaction(): void
    {
        $this->get(route('transactions.create', 'farm_close'))->assertRedirect(route('master.index', 'farms'));
        Livewire::test(TransactionForm::class, ['type' => 'farm_close'])->assertNotFound();
        $this->assertSame(0, Document::where('type', 'farm_close')->count());
    }

    public function test_forms_opened_before_replanting_cannot_spend_the_new_period_costs(): void
    {
        $this->expense($this->farmA, '100000');
        $harvest = Livewire::test(TransactionForm::class, ['type' => 'harvest'])->set('form.farm_id', $this->farmA)
            ->set('form.items.0.quantity', '10')->set('form.items.0.price', '1000')->set('form.items.0.harvest_number', 15)
            ->set('form.weights.0.gross', '10');
        $expense = Livewire::test(TransactionForm::class, ['type' => 'farm_expense'])->set('form.farm_id', $this->farmA)
            ->set('form.category_id', DB::table('categories')->where('type', 'farm_expense')->value('id'))->set('form.amount', '20000');
        $periods = app(FarmPeriods::class);
        $periods->close($this->owner, $this->farmA, $periods->current($this->farmA)->id, '2026-11-28');
        $periods->start($this->owner, $this->farmA, '2026-11-28', [$this->tomato->id]);
        $this->expense($this->farmA, '50000', '2026-11-28');
        $count = Document::count();
        $harvest->call('save', 'final')->assertHasErrors('transaction');
        $expense->call('save', 'final')->assertHasErrors('transaction');
        $this->assertSame($count, Document::count());
        $this->assertDatabaseCount('inventory_lots', 0);
        $this->assertSame('50000.00', app(Ledger::class)->balance('FARM_WIP'));
    }
}
