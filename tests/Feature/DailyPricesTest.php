<?php

namespace Tests\Feature;

use App\Livewire\DailyPriceSettings;
use App\Livewire\QuickEntry;
use App\Models\DailyClosing;
use App\Models\Document;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Services\Catalog;
use App\Services\DailyPrices;
use App\Services\Warehouse;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class DailyPricesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Party $farmer;

    private Product $tomato;

    private int $grade;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-28 10:00:00', 'Asia/Jakarta'));
        $this->owner = User::factory()->create(['role' => 'owner', 'active' => true]);
        $this->actingAs($this->owner);
        app(Catalog::class)->prepare($this->owner);
        $this->farmer = Party::create(['type' => 'farmer', 'name' => 'Petani harga', 'active' => true]);
        $this->tomato = Product::where('name', 'Tomat')->firstOrFail();
        $this->grade = $this->tomato->grades->first()->id;
    }

    private function prices(string $buy, string $sell = ''): void
    {
        app(DailyPrices::class)->save($this->owner, '2026-11-28', [$this->grade => ['buy' => $buy, 'sell' => $sell]]);
    }

    public function test_daily_prices_can_be_left_blank_and_set_later_without_recording_zero_prices(): void
    {
        Livewire::test(DailyPriceSettings::class, ['date' => '2026-11-28'])->call('save')->assertHasNoErrors();
        $this->assertSame(0, DB::table('price_histories')->count());
        Livewire::test(DailyPriceSettings::class, ['date' => '2026-11-28'])
            ->set('prices.'.$this->grade.'.buy', '5000')->set('prices.'.$this->grade.'.sell', '7000')
            ->call('save')->assertHasNoErrors()->assertDispatched('daily-prices-updated');
        $this->assertSame(2, DB::table('price_histories')->count());
        $this->assertSame(0, Document::count());
    }

    public function test_new_sale_items_follow_shared_prices_while_custom_prices_survive_an_update(): void
    {
        $customer = Party::create(['type' => 'customer', 'name' => 'Toke harga', 'active' => true]);
        $this->prices('5000', '7000');
        $form = Livewire::test(QuickEntry::class, ['type' => 'sale'])
            ->call('chooseParty', $customer->id)->call('selectProduct', $this->tomato->id)
            ->assertSet('form.items.0.price', '7000.00')->assertSet('form.items.0.price_mode', 'daily')
            ->call('selectProduct', $this->tomato->id, true)->call('useSpecialPrice', 1)
            ->set('form.items.1.price', '7500');
        $this->prices('5000', '7100');
        $form->call('refreshDailyPrices', '2026-11-28')->assertSet('form.items.0.price', '7100.00')
            ->assertSet('form.items.1.price', '7500')->assertSet('form.items.1.price_mode', 'custom');
    }

    public function test_saving_refreshes_daily_prices_before_posting_and_keeps_custom_prices(): void
    {
        $this->prices('5000');
        $form = Livewire::test(QuickEntry::class, ['type' => 'purchase'])
            ->call('chooseParty', $this->farmer->id)->call('selectProduct', $this->tomato->id)
            ->set('form.items.0.quantity', '2');
        $this->prices('5100');
        $form->call('save', 'final')->assertHasNoErrors();
        $this->assertSame('10200.00', Document::first()->total);
        $this->prices('5200');
        $this->assertSame('10200.00', Document::first()->fresh()->total);
    }

    public function test_draft_follows_the_latest_daily_price_when_resumed(): void
    {
        $this->prices('5000');
        Livewire::test(QuickEntry::class, ['type' => 'purchase'])->call('chooseParty', $this->farmer->id)
            ->call('selectProduct', $this->tomato->id)->set('form.items.0.quantity', '2')->call('save', 'draft')->assertHasNoErrors();
        $draft = Document::firstOrFail();
        $this->prices('5100');
        Livewire::test(QuickEntry::class, ['type' => 'purchase', 'documentId' => $draft->id])
            ->assertSet('form.items.0.price', '5100.00')->call('save', 'final')->assertHasNoErrors();
        $this->assertSame(1, Document::count());
        $this->assertSame('10200.00', $draft->fresh()->total);
    }

    public function test_a_warehouse_worker_cannot_set_daily_or_special_prices(): void
    {
        $worker = User::factory()->create(['role' => 'warehouse', 'active' => true]);
        $this->actingAs($worker);
        Livewire::test(DailyPriceSettings::class, ['date' => '2026-11-28'])->assertForbidden();
        Livewire::test(QuickEntry::class, ['type' => 'purchase'])->call('selectProduct', $this->tomato->id)
            ->call('useSpecialPrice', 0)->assertForbidden();
        $this->assertSame(0, DB::table('price_histories')->count());
    }

    public function test_closed_days_cannot_have_new_daily_prices(): void
    {
        DailyClosing::create(['operational_date' => '2026-11-28', 'status' => 'manual']);
        Livewire::test(DailyPriceSettings::class, ['date' => '2026-11-28'])->set('prices.'.$this->grade.'.buy', '5000')
            ->call('save')->assertHasErrors();
        $this->assertSame(0, DB::table('price_histories')->count());
    }

    public function test_sale_prefilled_from_stock_continues_to_follow_the_daily_price(): void
    {
        $this->prices('5000', '7000');
        $form = Livewire::withQueryParams(['grade' => $this->grade, 'quantity' => '2'])
            ->test(QuickEntry::class, ['type' => 'sale'])
            ->assertSet('form.items.0.price_mode', 'daily')->assertSet('form.items.0.price', '7000.00');
        $this->prices('5000', '7200');
        $form->call('refreshDailyPrices', '2026-11-28')->assertSet('form.items.0.price', '7200.00');
        $this->assertSame(0, Document::count());
    }

    public function test_two_open_price_dialogs_keep_changes_to_different_prices(): void
    {
        $this->prices('5000', '7000');
        $first = Livewire::test(DailyPriceSettings::class, ['date' => '2026-11-28']);
        $second = Livewire::test(DailyPriceSettings::class, ['date' => '2026-11-28']);
        $first->set('prices.'.$this->grade.'.buy', '5100')->call('save')->assertHasNoErrors();
        $second->set('prices.'.$this->grade.'.sell', '7100')->call('save')->assertHasNoErrors();
        $this->assertSame(0, bccomp('5100', app(Warehouse::class)->price($this->grade, '2026-11-28', 'buy'), 2));
        $this->assertSame(0, bccomp('7100', app(Warehouse::class)->price($this->grade, '2026-11-28', 'sell'), 2));
    }

    public function test_two_open_price_dialogs_cannot_silently_overwrite_the_same_price(): void
    {
        $this->prices('5000', '7000');
        $first = Livewire::test(DailyPriceSettings::class, ['date' => '2026-11-28']);
        $second = Livewire::test(DailyPriceSettings::class, ['date' => '2026-11-28']);
        $first->set('prices.'.$this->grade.'.buy', '5100')->call('save')->assertHasNoErrors();
        $second->set('prices.'.$this->grade.'.buy', '5200')->call('save')->assertHasErrors('prices.'.$this->grade.'.buy');
        $this->assertSame(0, bccomp('5100', app(Warehouse::class)->price($this->grade, '2026-11-28', 'buy'), 2));
    }

    public function test_entry_uses_the_daily_price_current_when_posting_starts(): void
    {
        $this->prices('5000');
        $form = Livewire::test(QuickEntry::class, ['type' => 'purchase'])
            ->call('chooseParty', $this->farmer->id)->call('selectProduct', $this->tomato->id)
            ->set('form.items.0.quantity', '2');
        $changed = false;
        DB::listen(function ($query) use (&$changed) {
            if (! $changed && str_contains($query->sql, 'business_locks')) {
                $changed = true;
                $this->prices('5100');
            }
        });

        $form->call('save', 'final')->assertHasNoErrors();
        $this->assertTrue($changed);
        $this->assertSame('10200.00', Document::first()->total);
        $this->assertSame('daily', Document::first()->payload['items'][0]['price_mode']);
    }
}
