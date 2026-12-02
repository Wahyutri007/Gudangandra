<?php

namespace Tests\Feature;

use App\Livewire\DailyPriceSettings;
use App\Livewire\ProductWorkspace;
use App\Livewire\QuickEntry;
use App\Models\Document;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Services\DailyPrices;
use App\Services\Warehouse;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class PersistentPricesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Product $product;

    private int $first;

    private int $second;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-30 10:00:00', 'Asia/Jakarta'));
        $this->owner = User::factory()->create(['role' => 'owner', 'active' => true]);
        $this->actingAs($this->owner);
        $this->product = Product::create(['name' => 'Sayur harga berlanjut', 'active' => true]);
        $this->first = $this->product->grades()->create(['name' => 'A', 'active' => true])->id;
        $this->second = $this->product->grades()->create(['name' => 'B', 'active' => true])->id;
    }

    private function savePrices(string $date, array $prices): int
    {
        return app(DailyPrices::class)->save($this->owner, $date, $prices);
    }

    private function assertPrice(?string $expected, int $grade, string $date, string $side): void
    {
        $actual = app(Warehouse::class)->price($grade, $date, $side);
        $this->assertSame($expected, $actual === null ? null : bcadd($actual, '0', 2));
    }

    public function test_shared_prices_apply_until_the_next_effective_date_with_newest_id_breaking_ties(): void
    {
        $this->savePrices('2026-11-27', [$this->first => ['buy' => '5000', 'sell' => '0']]);
        $this->savePrices('2026-11-29', [$this->first => ['buy' => '5200']]);
        $this->savePrices('2026-11-29', [$this->first => ['buy' => '5300']]);
        $this->savePrices('2026-11-28', [$this->first => ['buy' => '5100']]);
        $customer = Party::create(['type' => 'customer', 'name' => 'Harga pihak', 'active' => true]);
        foreach ([['2026-12-01', null, '9000'], ['2026-11-30', $customer->id, '9900']] as [$date, $party, $price]) {
            DB::table('price_histories')->insert(['product_grade_id' => $this->first, 'effective_date' => $date, 'side' => 'buy', 'party_id' => $party, 'price' => $price, 'reason' => 'Harga impor', 'user_id' => $this->owner->id]);
        }

        $this->assertPrice(null, $this->first, '2026-11-26', 'buy');
        $this->assertPrice('5000.00', $this->first, '2026-11-27', 'buy');
        $this->assertPrice('5100.00', $this->first, '2026-11-28', 'buy');
        $this->assertPrice('5300.00', $this->first, '2026-11-30', 'buy');
        $this->assertPrice('0.00', $this->first, '2026-11-30', 'sell');
        $this->assertPrice(null, $this->second, '2026-11-30', 'buy');
    }

    public function test_editor_loads_inherited_values_and_unchanged_saves_add_no_history(): void
    {
        $this->savePrices('2026-11-27', [$this->first => ['buy' => '5000', 'sell' => '0']]);
        $this->savePrices('2026-11-29', [$this->first => ['buy' => '5200']]);
        $this->savePrices('2026-11-28', [$this->first => ['buy' => '5100']]);
        DB::table('price_histories')->insert(['product_grade_id' => $this->first, 'effective_date' => '2026-12-01', 'side' => 'buy', 'party_id' => null, 'price' => '9000', 'reason' => 'Harga masa depan', 'user_id' => $this->owner->id]);
        $before = DB::table('price_histories')->count();

        Livewire::test(DailyPriceSettings::class, ['date' => '2026-11-30', 'standalone' => true])
            ->assertSet('prices.'.$this->first.'.buy', '5200.00')
            ->assertSet('prices.'.$this->first.'.sell', '0.00')
            ->assertSet('prices.'.$this->second.'.buy', '')
            ->call('save')->assertHasNoErrors();

        $this->assertSame(0, $this->savePrices('2026-11-30', [$this->first => ['buy' => '5200', 'sell' => '0']]));
        $this->assertDatabaseCount('price_histories', $before);
    }

    public function test_partial_grade_changes_preserve_inherited_and_concurrently_changed_prices(): void
    {
        $this->savePrices('2026-11-27', [
            $this->first => ['buy' => '5000', 'sell' => '7000'],
            $this->second => ['buy' => '4000', 'sell' => '0'],
        ]);
        $first = Livewire::test(DailyPriceSettings::class);
        $second = Livewire::test(DailyPriceSettings::class);
        $first->set('prices.'.$this->first.'.buy', '5100')->call('save')->assertHasNoErrors();
        $second->set('prices.'.$this->second.'.buy', '4200')->call('save')->assertHasNoErrors();

        $this->assertDatabaseCount('price_histories', 6);
        $this->assertPrice('5100.00', $this->first, '2026-11-30', 'buy');
        $this->assertPrice('7000.00', $this->first, '2026-11-30', 'sell');
        $this->assertPrice('4200.00', $this->second, '2026-11-30', 'buy');
        $this->assertPrice('0.00', $this->second, '2026-11-30', 'sell');
    }

    public function test_stale_inherited_price_is_rejected_after_a_same_date_change(): void
    {
        $this->savePrices('2026-11-27', [$this->first => ['buy' => '5000']]);
        $editor = Livewire::test(DailyPriceSettings::class)->set('prices.'.$this->first.'.buy', '5200');
        $this->savePrices('2026-11-30', [$this->first => ['buy' => '5100']]);

        $editor->call('save')->assertHasErrors('prices.'.$this->first.'.buy');
        $this->assertDatabaseCount('price_histories', 2);
        $this->assertPrice('5100.00', $this->first, '2026-11-30', 'buy');
    }

    public function test_stale_inherited_price_is_rejected_after_a_newer_backdated_effective_price(): void
    {
        $this->savePrices('2026-11-27', [$this->first => ['buy' => '5000']]);
        $editor = Livewire::test(DailyPriceSettings::class)->set('prices.'.$this->first.'.buy', '5200');
        $this->savePrices('2026-11-29', [$this->first => ['buy' => '5100']]);

        $editor->call('save')->assertHasErrors('prices.'.$this->first.'.buy');
        $this->assertDatabaseCount('price_histories', 2);
    }

    public function test_a_conflicting_grade_rolls_back_other_price_changes_in_the_same_save(): void
    {
        $this->savePrices('2026-11-27', [$this->first => ['buy' => '5000'], $this->second => ['buy' => '4000']]);
        $editor = Livewire::test(DailyPriceSettings::class)
            ->set('prices.'.$this->first.'.buy', '5200')->set('prices.'.$this->second.'.buy', '4200');
        $this->savePrices('2026-11-30', [$this->second => ['buy' => '4100']]);

        $editor->call('save')->assertHasErrors('prices.'.$this->second.'.buy');
        $this->assertDatabaseCount('price_histories', 3);
        $this->assertPrice('5000.00', $this->first, '2026-11-30', 'buy');
        $this->assertPrice('4100.00', $this->second, '2026-11-30', 'buy');
    }

    public function test_unrelated_older_and_future_prices_do_not_block_saving_the_current_effective_price(): void
    {
        $this->savePrices('2026-11-28', [$this->first => ['buy' => '5000']]);
        $editor = Livewire::test(DailyPriceSettings::class)->set('prices.'.$this->first.'.buy', '5200');
        $this->savePrices('2026-11-27', [$this->first => ['buy' => '4900']]);
        DB::table('price_histories')->insert(['product_grade_id' => $this->first, 'effective_date' => '2026-12-01', 'side' => 'buy', 'party_id' => null, 'price' => '9000', 'reason' => 'Harga masa depan', 'user_id' => $this->owner->id]);

        $editor->call('save')->assertHasNoErrors();
        $this->assertPrice('5200.00', $this->first, '2026-11-30', 'buy');
        $this->assertPrice('9000.00', $this->first, '2026-12-01', 'buy');
    }

    public function test_backdated_editor_uses_only_prices_effective_on_its_selected_date(): void
    {
        $this->savePrices('2026-11-27', [$this->first => ['buy' => '5000']]);
        $this->savePrices('2026-11-30', [$this->first => ['buy' => '5500']]);
        $editor = Livewire::test(DailyPriceSettings::class, ['date' => '2026-11-28'])
            ->assertSet('prices.'.$this->first.'.buy', '5000.00');
        $this->savePrices('2026-11-29', [$this->first => ['buy' => '5300']]);

        $editor->set('prices.'.$this->first.'.buy', '5100')->call('save')->assertHasNoErrors();
        $this->assertPrice('5100.00', $this->first, '2026-11-28', 'buy');
        $this->assertPrice('5500.00', $this->first, '2026-11-30', 'buy');
    }

    public function test_product_workspace_uses_inherited_prices_without_copying_unchanged_sides(): void
    {
        $this->savePrices('2026-11-27', [$this->first => ['buy' => '5000', 'sell' => '0']]);
        $editor = Livewire::test(ProductWorkspace::class, ['productId' => $this->product->id])
            ->assertSet('grades.0.buy', '5000.00')->assertSet('grades.0.sell', '0.00');
        $this->savePrices('2026-11-30', [$this->first => ['sell' => '7000']]);

        $editor->set('grades.0.buy', '5200')->call('save')->assertHasNoErrors();
        $this->assertDatabaseCount('price_histories', 4);
        $this->assertPrice('5200.00', $this->first, '2026-11-30', 'buy');
        $this->assertPrice('7000.00', $this->first, '2026-11-30', 'sell');
    }

    public function test_new_product_starts_with_active_a_and_b_grades(): void
    {
        Livewire::test(ProductWorkspace::class)->call('newProduct')
            ->assertSet('grades.0.name', 'A')->assertSet('grades.0.active', true)
            ->assertSet('grades.1.name', 'B')->assertSet('grades.1.active', true)
            ->set('details.name', 'Sayur grade bawaan')->call('save')->assertHasNoErrors();

        $product = Product::where('name', 'Sayur grade bawaan')->firstOrFail();
        $this->assertSame(['A', 'B'], $product->grades()->orderBy('id')->pluck('name')->all());
        $this->assertDatabaseCount('price_histories', 0);
    }

    public function test_final_receipt_keeps_its_inherited_price_and_amount_after_history_changes(): void
    {
        $this->savePrices('2026-11-27', [$this->first => ['buy' => '5000']]);
        $farmer = Party::create(['type' => 'farmer', 'name' => 'Petani harga berlanjut', 'active' => true]);
        Livewire::test(QuickEntry::class, ['type' => 'purchase'])
            ->set('form.operational_date', '2026-11-29')->call('chooseParty', $farmer->id)
            ->call('selectProduct', $this->product->id)->assertSet('form.items.0.price', '5000.00')
            ->set('form.items.0.quantity', '2')->call('save', 'final')->assertHasNoErrors();
        $receipt = Document::firstOrFail();

        $this->savePrices('2026-11-28', [$this->first => ['buy' => '5500']]);
        $this->assertPrice('5500.00', $this->first, '2026-11-29', 'buy');
        $this->assertSame('10000.00', $receipt->fresh()->total);
        $this->assertSame('5000.00', $receipt->items->sole()->price);
        $this->assertSame('2026-11-29', $receipt->operational_date->toDateString());
    }
}
