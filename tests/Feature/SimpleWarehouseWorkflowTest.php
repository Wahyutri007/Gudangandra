<?php

namespace Tests\Feature;

use App\Livewire\DailyPriceSettings;
use App\Livewire\QuickEntry;
use App\Models\DailyClosing;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Services\DailyPrices;
use Carbon\Carbon;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SimpleWarehouseWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Product $product;

    private int $first;

    private int $second;

    private int $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-28 10:00:00', 'Asia/Jakarta'));
        $this->owner = User::factory()->create(['role' => 'owner', 'active' => true]);
        $this->actingAs($this->owner);
        $this->product = Product::create(['name' => 'Tomat sederhana', 'active' => true]);
        $this->first = $this->product->grades()->create(['name' => 'Utama', 'active' => true])->id;
        $this->second = $this->product->grades()->create(['name' => 'Kedua', 'active' => true])->id;
        $this->other = Product::create(['name' => 'Kol sederhana', 'active' => true])->grades()->create(['name' => 'Utama', 'active' => true])->id;
        app(DailyPrices::class)->save($this->owner, '2026-11-28', [
            $this->first => ['buy' => '5000', 'sell' => '7000'],
            $this->second => ['buy' => '4000', 'sell' => '6000'],
            $this->other => ['buy' => '2000', 'sell' => '3000'],
        ]);
    }

    private function xpath(string $html): DOMXPath
    {
        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$html);

        return new DOMXPath($dom);
    }

    public function test_reporting_navigation_groups_reports_without_transaction_actions(): void
    {
        $response = $this->get(route('dashboard'))->assertOk();
        $links = $this->xpath($response->getContent())->query('//details[contains(@class,"nav-group")][.//a[@href="'.route('closings').'"]]//a');
        $this->assertSame([route('reports'), route('farms.dashboard'), route('forecasts'), route('crops.index'), route('closings')], array_map(fn ($link) => $link->getAttribute('href'), iterator_to_array($links)));
        $this->get(route('menu'))->assertOk()->assertDontSee(route('reports', ['mode' => 'ledger']), false);
        $this->actingAs(User::factory()->create(['role' => 'cashier', 'active' => true]));
        $this->get(route('menu'))->assertOk()->assertDontSee(route('reports'), false)->assertDontSee(route('closings'), false);
    }

    public static function goods(): array
    {
        return [['purchase', 'buy'], ['sale', 'sell']];
    }

    #[DataProvider('goods')]
    public function test_only_sales_show_an_editable_transaction_price(string $type, string $side): void
    {
        $form = Livewire::test(QuickEntry::class, ['type' => $type])->call('selectProduct', $this->product->id);
        $input = $this->xpath($form->html())->query('//input[@aria-label="Harga Tomat sederhana"]')->item(0);
        if ($type === 'sale') {
            $this->assertNotNull($input);
            $this->assertFalse($input->hasAttribute('readonly'));
        } else {
            $this->assertNull($input);
            $form->assertSee('Harga otomatis');
        }
        $form->assertDontSee('>Harga khusus</button>', false);
        $this->get(route('transactions.create', $type))->assertOk()->assertDontSee('Timbang &amp; sortir rinci', false);
    }

    #[DataProvider('goods')]
    public function test_daily_prices_from_goods_update_only_the_chosen_side_and_product(string $type, string $side): void
    {
        $opposite = $side === 'buy' ? 'sell' : 'buy';
        $editor = Livewire::test(DailyPriceSettings::class)->call('loadDate', '2026-11-28', $side, $this->product->id)
            ->assertSet('side', $side)->assertSet('productId', $this->product->id)
            ->assertSee('Harga '.($side === 'buy' ? 'beli' : 'jual').' Tomat sederhana Kedua', false)
            ->assertDontSee('Harga '.($side === 'buy' ? 'jual' : 'beli').' Tomat sederhana', false)
            ->assertDontSee('Harga beli Kol sederhana', false)->assertDontSee('Harga jual Kol sederhana', false);
        $editor->set('prices.'.$this->first.'.'.$side, '5500')->set('prices.'.$this->second.'.'.$side, '4500')
            ->set('prices.'.$this->first.'.'.$opposite, '9999')->set('prices.'.$this->other.'.'.$side, '9999')
            ->call('save')->assertHasNoErrors()->assertDispatched('daily-prices-saved')->assertDispatched('daily-prices-updated');
        $this->assertDatabaseHas('price_histories', ['product_grade_id' => $this->first, 'side' => $side, 'price' => '5500']);
        $this->assertDatabaseHas('price_histories', ['product_grade_id' => $this->second, 'side' => $side, 'price' => '4500']);
        $this->assertSame(0, DB::table('price_histories')->where('price', '9999')->count());
        $this->assertDatabaseCount('documents', 0);
    }

    public function test_invalid_closed_and_conflicting_prices_do_not_close_the_editor(): void
    {
        $editor = Livewire::test(DailyPriceSettings::class)->call('loadDate', '2026-11-28', 'buy', $this->product->id)
            ->set('prices.'.$this->first.'.buy', 'salah')->call('save')
            ->assertHasErrors('prices.'.$this->first.'.buy')->assertNotDispatched('daily-prices-saved');
        $editor->set('prices.'.$this->first.'.buy', '5500');
        app(DailyPrices::class)->save($this->owner, '2026-11-28', [$this->first => ['buy' => '5200']]);
        $editor->call('save')->assertHasErrors('prices.'.$this->first.'.buy')->assertNotDispatched('daily-prices-saved');
        DailyClosing::updateOrCreate(['operational_date' => '2026-11-28'], ['status' => 'manual']);
        Livewire::test(DailyPriceSettings::class)->call('loadDate', '2026-11-28', 'sell', $this->product->id)
            ->set('prices.'.$this->first.'.sell', '7500')->call('save')->assertHasErrors()->assertNotDispatched('daily-prices-saved');
        $this->assertDatabaseCount('price_histories', 7);
    }

    public function test_workers_cannot_edit_prices_or_open_the_price_editor(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'warehouse', 'active' => true]));
        $form = Livewire::test(QuickEntry::class, ['type' => 'purchase'])->call('selectProduct', $this->product->id);
        $input = $this->xpath($form->html())->query('//input[@aria-label="Harga Tomat sederhana"]')->item(0);
        $this->assertNull($input);
        Livewire::test(DailyPriceSettings::class)->assertForbidden();
    }

    public function test_report_print_uses_the_complete_filtered_pdf_instead_of_the_current_page(): void
    {
        $filters = ['mode' => 'items', 'from' => '2026-11-27', 'to' => '2026-11-28'];
        $response = $this->get(route('reports', $filters + ['page' => 2]))->assertOk()->assertSee('Rincian sayur');
        $printUrl = route('reports.export', ['format' => 'pdf', 'print' => 1] + $filters);
        $links = $this->xpath($response->getContent())->query('//a[@href="'.$printUrl.'"]');
        $this->assertSame(1, $links->length);
        $pdf = $this->get($printUrl)->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('inline;', $pdf->headers->get('content-disposition'));
    }

    public function test_purchase_uses_dates_without_asking_for_a_harvest_number(): void
    {
        $farmer = Party::create(['name' => 'Petani ringkas', 'type' => 'farmer', 'active' => true]);
        $form = Livewire::test(QuickEntry::class, ['type' => 'purchase'])->call('chooseParty', $farmer->id)
            ->call('selectProduct', $this->product->id)->set('form.items.0.quantity', '2');
        $picker = $this->xpath($form->html())->query('//select[@aria-label="Panen ke baris 1"]')->item(0);
        $this->assertNull($picker);
        $form->assertDontSee('Nomor lainnya (16+)')->assertSet('form.items.0.harvest_number', null)
            ->call('save', 'final')->assertHasNoErrors();
        $this->assertDatabaseCount('documents', 1);
    }
}
