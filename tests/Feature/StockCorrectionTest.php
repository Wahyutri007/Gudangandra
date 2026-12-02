<?php

namespace Tests\Feature;

use App\Livewire\StockCorrection;
use App\Models\Document;
use App\Models\Party;
use App\Models\Product;
use App\Models\ProductGrade;
use App\Models\User;
use App\Services\Ledger;
use App\Services\StockCorrections;
use App\Services\Warehouse;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class StockCorrectionTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private ProductGrade $grade;

    private Document $purchase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-28 10:00', 'Asia/Jakarta'));
        $this->owner = User::factory()->create(['role' => 'owner', 'active' => true]);
        $this->actingAs($this->owner);
        $product = Product::create(['name' => 'Tomat hitung', 'active' => true]);
        $this->grade = $product->grades()->create(['name' => 'A', 'active' => true]);
        $farmer = Party::create(['name' => 'Petani hitung', 'type' => 'farmer', 'active' => true]);
        $this->purchase = app(Warehouse::class)->submit($this->owner, 'purchase', [
            'operational_date' => '2026-11-28', 'status' => 'final', 'idempotency_key' => (string) Str::uuid(),
            'party_id' => $farmer->id, 'items' => [['product_grade_id' => $this->grade->id, 'quantity' => '100', 'price' => '5000', 'price_reason' => 'Harga disepakati']],
            'weights' => [['product_id' => $product->id, 'gross' => '100', 'tare' => '0']],
        ]);
    }

    private function input(string $actual, string $expected = '100'): array
    {
        return ['product_grade_id' => $this->grade->id, 'actual_quantity' => $actual, 'expected_quantity' => $expected,
            'idempotency_key' => (string) Str::uuid(), 'notes' => '', 'unit_cost' => ''];
    }

    public function test_actual_weight_reduces_stock_once_without_changing_harvest_or_farmer_rights(): void
    {
        $input = $this->input('97,5');
        $service = app(StockCorrections::class);
        $document = $service->save($this->owner, $input);
        $this->assertSame('out', $document->payload['direction']);
        $this->assertSame('2.500', $document->items->sole()->quantity);
        $this->assertSame('12500.00', $document->cost);
        $this->assertSame('97.500', $service->snapshot($this->grade->id)['quantity']);
        $this->assertSame($document->id, $service->save($this->owner, $input)->id);
        $this->assertDatabaseCount('documents', 2);
        $this->assertSame('100.000', $this->purchase->items->sole()->quantity);
        $this->assertSame('500000.00', app(Ledger::class)->outstanding($this->purchase));
        $totals = DB::table('journal_lines')->selectRaw('SUM(debit) as debit, SUM(credit) as credit')->first();
        $this->assertSame(0, bccomp($totals->debit, $totals->credit, 2));
    }

    public function test_extra_stock_uses_recorded_cost_even_if_a_client_submits_another_price(): void
    {
        $document = app(StockCorrections::class)->save($this->owner, array_replace($this->input('103'), ['unit_cost' => '9999']));
        $this->assertSame('in', $document->payload['direction']);
        $this->assertSame('15000.00', $document->cost);
        $this->assertSame('103.000', app(StockCorrections::class)->snapshot($this->grade->id)['quantity']);
        $this->assertSame('500000.00', app(Ledger::class)->outstanding($this->purchase));
    }

    public function test_new_stock_requires_cost_only_when_there_is_no_recorded_cost(): void
    {
        $newGrade = $this->grade->product->grades()->create(['name' => 'B', 'active' => true]);
        $input = array_replace($this->input('2', '0'), ['product_grade_id' => $newGrade->id]);
        try {
            app(StockCorrections::class)->save($this->owner, $input);
            $this->fail('Unvalued new stock was accepted.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('form.unit_cost', $e->errors());
        }
        $document = app(StockCorrections::class)->save($this->owner, array_replace($input, ['unit_cost' => '4500']));
        $this->assertSame('9000.00', $document->cost);
    }

    public function test_changed_stock_is_not_overwritten_and_equal_counts_create_no_transaction(): void
    {
        $service = app(StockCorrections::class);
        $this->assertNull($service->save($this->owner, $this->input('100')));
        $service->save($this->owner, $this->input('99'));
        try {
            $service->save($this->owner, $this->input('97'));
            $this->fail('A stale count overwrote changed stock.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('form.stock_snapshot', $e->errors());
        }
        $this->assertSame('99.000', $service->snapshot($this->grade->id)['quantity']);
        $this->assertDatabaseCount('documents', 2);
    }

    public function test_simple_form_accepts_actual_weight_and_saves_with_one_action(): void
    {
        Livewire::test(StockCorrection::class)->call('selectGrade', $this->grade->id)
            ->assertSet('expectedQuantity', '100.000')->assertSee('Berat sebenarnya (kg)')
            ->assertDontSee('Simpan sementara')->assertDontSee('Hasil opname')
            ->set('form.actual_quantity', '97')->call('save')->assertHasNoErrors()->assertRedirect();
        $this->assertSame('97.000', app(StockCorrections::class)->snapshot($this->grade->id)['quantity']);
        $this->get(route('transactions.create', 'adjustment'))->assertOk()->assertSee('Berat sebenarnya (kg)')->assertDontSee('Hasil opname');
    }

    public function test_staff_cannot_use_the_stock_correction_form(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'warehouse', 'active' => true]));
        Livewire::test(StockCorrection::class)->assertForbidden();
    }

    public function test_client_fields_cannot_replace_the_locked_stock_snapshot_or_request_key(): void
    {
        Livewire::test(StockCorrection::class)->call('selectGrade', $this->grade->id)
            ->set('form.expected_quantity', '0')->set('form.idempotency_key', 'forged')
            ->set('form.actual_quantity', '97')->call('save')->assertHasNoErrors()->assertRedirect();
        $this->assertSame('97.000', app(StockCorrections::class)->snapshot($this->grade->id)['quantity']);
    }

    public function test_zero_count_clears_stock_and_a_later_count_can_use_the_last_recorded_cost(): void
    {
        $service = app(StockCorrections::class);
        $service->save($this->owner, $this->input('0'));
        $this->assertSame('0.000', $service->snapshot($this->grade->id)['quantity']);
        $document = $service->save($this->owner, $this->input('2', '0'));
        $this->assertSame('10000.00', $document->cost);
    }

    public function test_a_changed_replay_is_rejected_and_does_not_adjust_stock_twice(): void
    {
        $input = $this->input('97');
        $service = app(StockCorrections::class);
        $service->save($this->owner, $input);
        try {
            $service->save($this->owner, array_replace($input, ['actual_quantity' => '96']));
            $this->fail('Changed duplicate request was accepted.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('form.actual_quantity', $e->errors());
        }
        $this->assertDatabaseCount('documents', 2);
    }

    public function test_stale_form_refreshes_the_visible_stock_before_the_user_retries(): void
    {
        $component = Livewire::test(StockCorrection::class)->call('selectGrade', $this->grade->id)->set('form.actual_quantity', '97');
        app(StockCorrections::class)->save($this->owner, $this->input('99'));
        $component->call('save')->assertHasErrors('form.stock_snapshot')->assertSet('expectedQuantity', '99.000');
        $component->call('save')->assertHasNoErrors()->assertRedirect();
        $this->assertSame('97.000', app(StockCorrections::class)->snapshot($this->grade->id)['quantity']);
    }

    public function test_reversed_purchases_cannot_supply_the_cost_of_extra_stock(): void
    {
        $service = app(StockCorrections::class);
        $service->save($this->owner, $this->input('0'));
        $newGrade = $this->grade->product->grades()->create(['name' => 'B', 'active' => true]);
        foreach ([$this->grade->id => '5000.00', $newGrade->id => null] as $gradeId => $expectedCost) {
            $wrongPurchase = app(Warehouse::class)->submit($this->owner, 'purchase', [
                'operational_date' => '2026-11-28', 'status' => 'final', 'idempotency_key' => (string) Str::uuid(),
                'party_id' => $this->purchase->party_id,
                'items' => [['product_grade_id' => $gradeId, 'quantity' => '2', 'price' => '9000', 'price_reason' => 'Harga salah']],
                'weights' => [['product_id' => $this->grade->product_id, 'gross' => '2', 'tare' => '0']],
            ]);
            app(Warehouse::class)->submit($this->owner, 'reversal', [
                'operational_date' => '2026-11-28', 'status' => 'final', 'idempotency_key' => (string) Str::uuid(),
                'reference_id' => $wrongPurchase->id, 'notes' => 'Batalkan pembelian salah',
            ]);
            $this->assertSame($expectedCost, $service->snapshot($gradeId)['unit_cost']);
        }
        $document = $service->save($this->owner, $this->input('2', '0'));
        $this->assertSame('10000.00', $document->cost);
    }
}
