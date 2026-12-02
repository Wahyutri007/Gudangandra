<?php

namespace Tests\Feature;

use App\Livewire\DailyPriceSettings;
use App\Livewire\PriceDayStart;
use App\Models\DailyClosing;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Services\DailyPrices;
use App\Services\PriceDays;
use App\Services\Warehouse;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class PriceDayStartTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private int $first;

    private int $second;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-28 10:00', 'Asia/Jakarta'));
        $this->owner = User::factory()->create(['role' => 'owner', 'active' => true]);
        $this->actingAs($this->owner);
        $product = Product::create(['name' => 'Sayur pembuka hari', 'active' => true]);
        $this->first = $product->grades()->create(['name' => 'A', 'active' => true])->id;
        $this->second = $product->grades()->create(['name' => 'B', 'active' => true])->id;
        app(DailyPrices::class)->save($this->owner, '2026-11-27', [
            $this->first => ['buy' => '5000', 'sell' => '7000'],
            $this->second => ['buy' => '4000', 'sell' => '0'],
        ]);
    }

    public function test_legacy_carry_choice_preserves_effective_prices_without_duplicating_history(): void
    {
        app(DailyPrices::class)->save($this->owner, '2026-11-28', [$this->first => ['sell' => '7500']]);
        $before = DB::table('price_histories')->count();
        Livewire::test(PriceDayStart::class)->assertSet('pending', true)
            ->call('choose', 'carry')->assertHasNoErrors()->assertSet('pending', false)
            ->assertDispatched('daily-prices-updated', date: '2026-11-28');
        $this->assertSame('7500.00', bcadd(app(Warehouse::class)->price($this->first, '2026-11-28', 'sell'), '0', 2));
        $this->assertSame('5000.00', bcadd(app(Warehouse::class)->price($this->first, '2026-11-28', 'buy'), '0', 2));
        $this->assertSame('0.00', bcadd(app(Warehouse::class)->price($this->second, '2026-11-28', 'sell'), '0', 2));
        $this->assertSame($before, DB::table('price_histories')->count());
        Livewire::test(PriceDayStart::class)->assertSet('pending', false)->call('choose', 'carry')->assertHasNoErrors();
        $this->assertSame($before, DB::table('price_histories')->count());
        $this->assertDatabaseCount('price_days', 1);
        $this->assertDatabaseCount('documents', 0);
    }

    public function test_legacy_blank_choice_leaves_inherited_prices_and_history_unchanged(): void
    {
        Livewire::test(PriceDayStart::class)->call('choose', 'blank')->assertHasNoErrors()->assertSet('pending', false);
        $this->assertSame('5000.00', bcadd(app(Warehouse::class)->price($this->first, '2026-11-28', 'buy'), '0', 2));
        $this->assertSame(4, DB::table('price_histories')->count());
        $this->assertFalse(app(PriceDays::class)->needsDecision('2026-11-28'));
        app(DailyPrices::class)->save($this->owner, '2026-11-28', [$this->first => ['buy' => '5500']]);
        $this->assertSame('5500.00', bcadd(app(Warehouse::class)->price($this->first, '2026-11-28', 'buy'), '0', 2));
    }

    public function test_change_opens_the_existing_price_editor_and_next_day_prompts_again_in_jakarta_time(): void
    {
        Livewire::test(PriceDayStart::class)->call('choose', 'change')->assertHasNoErrors()
            ->assertDispatched('price-day-chosen', edit: true, date: '2026-11-28');
        $this->travelTo(Carbon::parse('2026-11-29 00:01', 'Asia/Jakarta'));
        Livewire::test(PriceDayStart::class)->assertSet('pending', true)->assertSet('date', '2026-11-29');
    }

    public function test_changing_only_one_grade_keeps_previous_prices_and_does_not_require_unpriced_grades(): void
    {
        $product = Product::create(['name' => 'Sayur baru tanpa harga', 'active' => true]);
        $unpriced = $product->grades()->create(['name' => 'A', 'active' => true]);
        app(DailyPrices::class)->save($this->owner, '2026-11-28', [$this->first => ['sell' => '7500']]);

        Livewire::test(PriceDayStart::class)->assertSee('Ubah beberapa harga')
            ->call('choose', 'change')->assertHasNoErrors()
            ->assertDispatched('price-day-chosen', edit: true, date: '2026-11-28');

        $this->assertSame('4000.00', bcadd(app(Warehouse::class)->price($this->second, '2026-11-28', 'buy') ?? '-1', '0', 2));
        $before = DB::table('price_histories')->count();
        Livewire::test(DailyPriceSettings::class)
            ->set('selectedProduct', DB::table('product_grades')->where('id', $this->second)->value('product_id'))
            ->set('selectedGrade', $this->second)
            ->set('prices.'.$this->second.'.buy', '4200')->call('save')->assertHasNoErrors();

        $this->assertSame($before + 1, DB::table('price_histories')->count());
        $warehouse = app(Warehouse::class);
        $this->assertSame('4200.00', bcadd($warehouse->price($this->second, '2026-11-28', 'buy'), '0', 2));
        $this->assertSame('0.00', bcadd($warehouse->price($this->second, '2026-11-28', 'sell'), '0', 2));
        $this->assertSame('5000.00', bcadd($warehouse->price($this->first, '2026-11-28', 'buy'), '0', 2));
        $this->assertSame('7500.00', bcadd($warehouse->price($this->first, '2026-11-28', 'sell'), '0', 2));
        $this->assertNull($warehouse->price($unpriced->id, '2026-11-28', 'buy'));
        $this->assertNull($warehouse->price($unpriced->id, '2026-11-28', 'sell'));
        $this->assertDatabaseHas('price_days', ['operational_date' => '2026-11-28', 'choice' => 'change', 'copied_prices' => 0]);
        $this->assertDatabaseCount('documents', 0);
    }

    public function test_defer_preserves_form_work_and_only_defers_for_this_session_and_day(): void
    {
        $component = Livewire::test(PriceDayStart::class)->call('defer')->assertSet('pending', false);
        Livewire::test(PriceDayStart::class)->assertSet('pending', false);
        $this->assertDatabaseCount('price_days', 0);
        $this->travelTo(Carbon::parse('2026-11-29 00:01', 'Asia/Jakarta'));
        $component->call('checkDay')->assertSet('pending', true)->assertSet('date', '2026-11-29');
    }

    public function test_inactive_grades_and_customer_specific_prices_are_not_copied(): void
    {
        $customer = Party::create(['type' => 'customer', 'name' => 'Toke harga khusus lama', 'active' => true]);
        DB::table('price_histories')->insert(['product_grade_id' => $this->first, 'side' => 'sell', 'effective_date' => '2026-11-27', 'party_id' => $customer->id, 'price' => '9900', 'user_id' => $this->owner->id, 'reason' => 'Harga khusus lama']);
        DB::table('product_grades')->where('id', $this->second)->update(['active' => false]);
        Livewire::test(PriceDayStart::class)->call('choose', 'carry')->assertHasNoErrors();
        $this->assertSame('4000.00', bcadd(app(Warehouse::class)->price($this->second, '2026-11-28', 'buy'), '0', 2));
        $this->assertSame(0, DB::table('price_histories')->where('effective_date', '2026-11-28')->count());
        $this->assertSame('7000.00', bcadd(app(Warehouse::class)->price($this->first, '2026-11-28', 'sell'), '0', 2));
    }

    public function test_closed_days_and_unpermitted_workers_cannot_prepare_prices(): void
    {
        DailyClosing::create(['operational_date' => '2026-11-28', 'status' => 'manual']);
        Livewire::test(PriceDayStart::class)->assertSet('pending', false)
            ->call('choose', 'carry')->assertHasErrors();
        $this->assertDatabaseCount('price_days', 0);
        $this->actingAs(User::factory()->create(['role' => 'warehouse', 'active' => true]));
        Livewire::test(PriceDayStart::class)->assertForbidden();
    }
}
