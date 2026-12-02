<?php

namespace Tests\Feature;

use App\Livewire\DailyPriceSettings;
use App\Livewire\EasyEntry;
use App\Livewire\QuickEntry;
use App\Livewire\TransactionForm;
use App\Models\Document;
use App\Models\Party;
use App\Models\Product;
use App\Models\ProductGrade;
use App\Models\User;
use App\Services\DailyPrices;
use App\Services\Warehouse;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class DailyPricePageTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Party $farmer;

    private Party $customer;

    private Product $tomato;

    private ProductGrade $grade;

    private ProductGrade $second;

    private ProductGrade $cabbage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-28 12:00:00', 'Asia/Jakarta'));
        $this->owner = User::factory()->create(['role' => 'owner', 'active' => true]);
        $this->actingAs($this->owner);
        $this->farmer = Party::create(['name' => 'Petani papan harga', 'type' => 'farmer', 'active' => true]);
        $this->customer = Party::create(['name' => 'Toke papan harga', 'type' => 'customer', 'active' => true]);
        $this->tomato = Product::create(['name' => 'Tomat papan', 'active' => true]);
        $this->grade = $this->tomato->grades()->create(['name' => 'Utama', 'active' => true]);
        $this->second = $this->tomato->grades()->create(['name' => 'Kedua', 'active' => true]);
        $cabbage = Product::create(['name' => 'Kol papan', 'active' => true]);
        $this->cabbage = $cabbage->grades()->create(['name' => 'Utama', 'active' => true]);
    }

    private function prices(): void
    {
        app(DailyPrices::class)->save($this->owner, '2026-11-28', [$this->grade->id => ['buy' => '5000', 'sell' => '7000']]);
    }

    private function legacySpecial(): void
    {
        DB::table('price_histories')->insert(['product_grade_id' => $this->grade->id, 'effective_date' => '2026-11-28', 'side' => 'sell', 'party_id' => $this->customer->id, 'price' => '6800', 'reason' => 'Aturan khusus lama', 'user_id' => $this->owner->id]);
    }

    private function stock(): void
    {
        app(Warehouse::class)->submit($this->owner, 'purchase', ['operational_date' => '2026-11-28', 'idempotency_key' => (string) Str::uuid(), 'status' => 'final', 'party_id' => $this->farmer->id,
            'items' => [['product_grade_id' => $this->grade->id, 'quantity' => '10', 'price' => '5000', 'price_reason' => 'Harga umum']],
            'weights' => [['product_id' => $this->tomato->id, 'gross' => '10', 'tare' => '0']]]);
    }

    public function test_price_page_shows_all_active_vegetables_and_grades_for_bulk_entry(): void
    {
        $inactive = $this->tomato->grades()->create(['name' => 'Nonaktif papan', 'active' => false]);
        $this->get(route('master.index', 'prices'))->assertOk()->assertSeeLivewire(DailyPriceSettings::class)
            ->assertSee('Harga beli Tomat papan Utama', false)->assertSee('Harga jual Tomat papan Kedua', false)
            ->assertSee('Harga beli Kol papan Utama', false)->assertSee('Simpan perubahan')->assertDontSee('Toke khusus (opsional)')
            ->assertDontSee('Harga beli Tomat papan '.$inactive->name, false);
    }

    public function test_board_saves_prices_for_multiple_grades_and_products_together(): void
    {
        Livewire::test(DailyPriceSettings::class, ['date' => '2026-11-28', 'standalone' => true])
            ->set('prices.'.$this->grade->id.'.buy', '5000')->set('prices.'.$this->grade->id.'.sell', '7000')
            ->set('prices.'.$this->second->id.'.buy', '4000')->set('prices.'.$this->second->id.'.sell', '6000')
            ->set('prices.'.$this->cabbage->id.'.sell', '3000')->call('save')->assertHasNoErrors();
        $this->assertSame(5, DB::table('price_histories')->count());
        $this->assertSame(0, DB::table('price_histories')->whereNotNull('party_id')->count());
        $this->assertSame('6000.00', bcadd(app(Warehouse::class)->price($this->second->id, '2026-11-28', 'sell'), '0', 2));
        $this->assertNull(app(Warehouse::class)->price($this->cabbage->id, '2026-11-28', 'buy'));
    }

    public function test_all_sale_forms_start_from_general_daily_price_instead_of_legacy_customer_price(): void
    {
        $this->prices();
        $this->legacySpecial();
        foreach ([QuickEntry::class, EasyEntry::class] as $component) {
            Livewire::test($component, ['type' => 'sale'])->call('chooseParty', $this->customer->id)->call('selectProduct', $this->tomato->id)->set('form.items.0.product_grade_id', $this->grade->id)->assertSet('form.items.0.price', fn ($price) => bccomp((string) $price, '7000', 2) === 0);
        }
        Livewire::test(TransactionForm::class, ['type' => 'sale'])->set('form.party_id', $this->customer->id)->set('form.items.0.product_grade_id', $this->grade->id)->assertSet('form.items.0.price', fn ($price) => bccomp((string) $price, '7000', 2) === 0);
    }

    public function test_filtering_the_board_keeps_other_unsaved_prices_and_invalid_bulk_input_rolls_back(): void
    {
        $board = Livewire::test(DailyPriceSettings::class, ['standalone' => true])
            ->set('prices.'.$this->grade->id.'.sell', '7000')->set('search', 'Kol papan')
            ->assertDontSee('Harga jual Tomat papan Utama', false)
            ->assertSet('prices.'.$this->grade->id.'.sell', '7000')
            ->set('prices.'.$this->cabbage->id.'.buy', 'salah')->call('save')->assertHasErrors('prices.'.$this->cabbage->id.'.buy');
        $this->assertDatabaseCount('price_histories', 0);
        $board->set('prices.'.$this->cabbage->id.'.buy', '3000')->call('save')->assertHasNoErrors();
        $this->assertDatabaseCount('price_histories', 2);
    }

    public function test_special_sale_price_is_only_for_that_invoice_and_next_invoice_starts_from_daily_price(): void
    {
        $this->prices();
        $this->stock();
        $form = Livewire::test(QuickEntry::class, ['type' => 'sale'])->call('chooseParty', $this->customer->id)->call('selectProduct', $this->tomato->id)->set('form.items.0.product_grade_id', $this->grade->id)
            ->call('useSpecialPrice', 0)->set('form.items.0.price', '6800')->set('form.items.0.quantity', '2')->call('save', 'final')->assertHasNoErrors();
        $sale = Document::where('type', 'sale')->firstOrFail();
        $this->assertSame('13600.00', $sale->total);
        $form->call('selectProduct', $this->tomato->id)->set('form.items.0.product_grade_id', $this->grade->id)->assertSet('form.items.0.price', '7000.00');
        $this->assertSame(0, DB::table('price_histories')->whereNotNull('party_id')->count());
        $this->assertSame('7000.00', bcadd(app(Warehouse::class)->price($this->grade->id, '2026-11-28', 'sell'), '0', 2));
        app(DailyPrices::class)->save($this->owner, '2026-11-28', [$this->grade->id => ['sell' => '7500']]);
        $this->assertSame('6800.00', $sale->fresh()->items->sole()->price);
    }

    public function test_old_easy_form_cannot_persist_a_customer_rule_even_if_remember_prices_is_enabled(): void
    {
        $this->prices();
        $this->stock();
        Livewire::test(EasyEntry::class, ['type' => 'sale'])->call('chooseParty', $this->customer->id)->call('selectProduct', $this->tomato->id)->set('form.items.0.product_grade_id', $this->grade->id)
            ->set('form.items.0.price', '6800')->set('form.items.0.quantity', '2')->set('rememberPrices', true)->call('save', 'final')->assertHasNoErrors();
        $this->assertSame(0, DB::table('price_histories')->whereNotNull('party_id')->count());
    }

    public function test_legacy_master_endpoint_rejects_per_customer_prices(): void
    {
        $this->post(route('master.save', 'prices'), ['product_grade_id' => $this->grade->id, 'effective_date' => '2026-11-28', 'side' => 'sell', 'party_id' => $this->customer->id, 'price' => '6800', 'reason' => 'Harga toke'])
            ->assertSessionHasErrors('party_id');
        $this->assertSame(0, DB::table('price_histories')->count());
    }

    public function test_board_permissions_and_transaction_dialog_still_work(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'finance', 'active' => true]))->get(route('master.index', 'prices'))->assertOk()->assertSee('Simpan perubahan');
        Livewire::test(DailyPriceSettings::class, ['date' => '2026-11-28'])->assertSee('Harga sayur')->assertSee('Simpan perubahan')->assertSee('Harga terakhir tetap berlaku sampai diubah');
        $this->actingAs(User::factory()->create(['role' => 'warehouse', 'active' => true]))->get(route('master.index', 'prices'))->assertForbidden();
    }
}
