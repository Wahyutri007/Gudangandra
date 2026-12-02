<?php

namespace Tests\Feature;

use App\Livewire\QuickEntry;
use App\Models\Document;
use App\Models\InventoryLot;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Services\Catalog;
use App\Services\DailyPrices;
use App\Services\Ledger;
use App\Services\Warehouse;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class QuickEntryTest extends TestCase
{
    use RefreshDatabase;

    private Party $farmer;

    private Party $customer;

    private Product $tomato;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-28 10:00:00', 'Asia/Jakarta'));
        $owner = User::factory()->create(['role' => 'owner', 'active' => true]);
        $this->actingAs($owner);
        app(Catalog::class)->prepare($owner);
        $this->farmer = Party::create(['name' => 'Petani cepat', 'type' => 'farmer', 'active' => true]);
        $this->customer = Party::create(['name' => 'Pembeli cepat', 'type' => 'customer', 'active' => true]);
        $this->tomato = Product::where('name', 'Tomat')->firstOrFail();
        app(DailyPrices::class)->save($owner, '2026-11-28', [$this->tomato->grades->first()->id => ['buy' => '5000']]);
    }

    private function purchase(string $quantity = '10', string $price = '5000')
    {
        return Livewire::test(QuickEntry::class, ['type' => 'purchase'])
            ->call('chooseParty', $this->farmer->id)->call('selectProduct', $this->tomato->id)
            ->set('form.items.0.quantity', $quantity)->set('form.items.0.price', $price);
    }

    public function test_purchase_page_shows_people_and_vegetables_together(): void
    {
        $this->get(route('transactions.create', 'purchase'))->assertOk()
            ->assertSee('data-testid="quick-people"', false)->assertSee('data-testid="quick-goods"', false)
            ->assertSee('Petani cepat')->assertSee('Pilih Tomat')->assertDontSee('Langkah 1 dari');
    }

    public function test_saving_prepares_the_next_entry_without_leaving_the_page_or_reusing_the_key(): void
    {
        $form = $this->purchase();
        $key = $form->get('form.idempotency_key');
        $form->call('save', 'final')->assertHasNoErrors()->assertNoRedirect()
            ->assertSet('form.party_id', $this->farmer->id)->assertSet('form.items', [])
            ->assertSee('Tersimpan')->assertSee('Cetak nota');
        $this->assertNotSame($key, $form->get('form.idempotency_key'));
        $this->assertSame('10.000', InventoryLot::first()->remaining_quantity);

        $form->call('selectProduct', $this->tomato->id)->set('form.items.0.quantity', '2')
            ->set('form.items.0.price', '5000')->call('save', 'final')->assertHasNoErrors()->assertNoRedirect();
        $this->assertSame(2, Document::where('type', 'purchase')->count());
        $this->assertSame(2, DB::table('journal_entries')->count());
        $this->assertSame('60000.00', app(Ledger::class)->balance('INVENTORY'));
    }

    public function test_new_purchase_uses_the_central_price_even_when_a_client_changes_the_price(): void
    {
        $this->purchase('2', '5300')->call('save', 'final')->assertHasNoErrors();
        $this->assertSame('5000.00', Document::first()->items->first()->price);
        $this->assertSame(1, DB::table('price_histories')->count());
    }

    public function test_short_stock_preserves_the_current_customer_and_items(): void
    {
        $this->purchase('2')->call('save', 'final')->assertHasNoErrors();
        Livewire::test(QuickEntry::class, ['type' => 'sale'])
            ->call('chooseParty', $this->customer->id)->call('selectProduct', $this->tomato->id)
            ->set('form.items.0.quantity', '3')->set('form.items.0.price', '7000')
            ->call('save', 'final')->assertHasErrors('form.items.0.quantity')->assertNoRedirect()
            ->assertSet('form.party_id', $this->customer->id)->assertSet('form.items.0.quantity', '3');
        $this->assertSame(0, Document::where('type', 'sale')->count());
        $this->assertSame('2.000', InventoryLot::first()->remaining_quantity);
    }

    public function test_a_quick_draft_can_be_resumed_and_finalized_once(): void
    {
        $this->purchase('2,5')->call('save', 'draft')->assertHasNoErrors()->assertNoRedirect();
        $draft = Document::firstOrFail();
        $this->assertSame(0, InventoryLot::count());
        $this->get(route('documents.edit', $draft))->assertOk()->assertSee('data-testid="quick-goods"', false);
        Livewire::test(QuickEntry::class, ['type' => 'purchase', 'documentId' => $draft->id])
            ->assertSet('form.items.0.quantity', '2,5')->call('save', 'final')->assertHasNoErrors()->assertNoRedirect();
        $this->assertSame(1, Document::count());
        $this->assertSame('2.500', InventoryLot::first()->remaining_quantity);
    }

    public static function paymentMethods(): array
    {
        return [
            'barang masuk bayar nanti' => ['purchase', 'later', '0.00'],
            'barang masuk lunas' => ['purchase', 'now', '10000.00'],
            'barang masuk separuh' => ['purchase', 'part', '5000.00'],
            'barang keluar bayar nanti' => ['sale', 'later', '0.00'],
            'barang keluar lunas' => ['sale', 'now', '10000.00'],
            'barang keluar separuh' => ['sale', 'part', '5000.00'],
        ];
    }

    #[DataProvider('paymentMethods')]
    public function test_goods_default_to_pay_later_and_allow_full_or_partial_payment(string $type, string $method, string $paid): void
    {
        $cash = DB::table('cash_accounts')->value('id');
        app(Warehouse::class)->submit(auth()->user(), 'opening', [
            'operational_date' => '2026-11-28', 'idempotency_key' => (string) Str::uuid(), 'status' => 'final',
            'account_code' => 'CASH', 'cash_account_id' => $cash, 'amount' => '100000',
        ]);
        if ($type === 'sale') {
            $this->purchase('4')->call('save', 'final')->assertHasNoErrors();
        }

        $form = Livewire::test(QuickEntry::class, ['type' => $type])
            ->assertSet('paymentChoice', 'later')->assertSet('form.paid', '0')
            ->assertSee('Bayar nanti')->assertSee('Lunas')->assertSee('Bayar sebagian')
            ->assertDontSee('Janji pembayaran')->assertDontSee('Tanggal janji bayar')
            ->call('chooseParty', $type === 'purchase' ? $this->farmer->id : $this->customer->id)
            ->call('selectProduct', $this->tomato->id)
            ->set('form.items.0.quantity', '2')->set('form.items.0.price', '5000')
            ->set('form.collection_plan', 'date')->set('form.due_date', '2026-11-29');
        if ($method !== 'later') {
            $form->set('paymentChoice', $method);
        }
        if ($method === 'part') {
            $form->set('form.paid', '5000');
        }
        $form->assertDontSee('Janji pembayaran')->assertDontSee('Tanggal janji bayar');
        $form->assertDontSee('Uang dari')->assertDontSee('Uang masuk ke');
        $form->call('save', 'final')->assertHasNoErrors()->assertNoRedirect()
            ->assertSet('paymentChoice', 'later')->assertSet('form.paid', '0');

        $document = Document::where('type', $type)->latest('id')->firstOrFail();
        $this->assertSame($method, $document->payload['payment_choice']);
        $this->assertSame($paid, $document->paid);
        $this->assertNull($document->collection_plan);
        $this->assertNull($document->due_date);
        $this->assertSame(bcsub('10000', $paid, 2), app(Ledger::class)->outstanding($document));
        $expectedCash = $type === 'purchase' ? bcsub('100000', $paid, 2) : bcadd('100000', $paid, 2);
        $this->assertSame($expectedCash, app(Ledger::class)->balance('CASH', cash: $cash));
    }

    public function test_goods_use_an_active_cash_account_even_if_a_bank_is_listed_first(): void
    {
        DB::table('cash_accounts')->update(['active' => false]);
        $bank = DB::table('cash_accounts')->insertGetId(['name' => 'Bank lebih awal', 'kind' => 'bank', 'active' => true]);
        $cash = DB::table('cash_accounts')->insertGetId(['name' => 'Kas pembayaran otomatis', 'kind' => 'cash', 'active' => true]);
        app(Warehouse::class)->submit(auth()->user(), 'opening', [
            'operational_date' => '2026-11-28', 'idempotency_key' => (string) Str::uuid(), 'status' => 'final',
            'account_code' => 'CASH', 'cash_account_id' => $cash, 'amount' => '10000',
        ]);
        $this->purchase('2')->assertSet('form.cash_account_id', $cash)->set('paymentChoice', 'part')
            ->set('form.paid', '3000')->set('form.cash_account_id', $bank)->call('save', 'final')->assertHasNoErrors();
        $purchase = Document::where('type', 'purchase')->sole();
        $this->assertSame($cash, $purchase->cash_account_id);
        $this->assertSame('7000.00', app(Ledger::class)->balance('CASH', cash: $cash));
        $this->assertSame('0.00', app(Ledger::class)->balance('CASH', cash: $bank));
    }

    public function test_unpaid_goods_can_be_saved_without_active_cash_but_a_payment_requires_cash(): void
    {
        DB::table('cash_accounts')->update(['active' => false]);
        DB::table('cash_accounts')->insert(['name' => 'Bank tanpa kas tunai', 'kind' => 'bank', 'active' => true]);
        $this->purchase('2')->call('save', 'final')->assertHasNoErrors();
        $this->purchase('1')->set('paymentChoice', 'now')->call('save', 'final')->assertHasErrors('form.cash_account_id')
            ->assertSee('Aktifkan kas tunai');
        $this->assertSame(1, Document::where('type', 'purchase')->count());
    }
}
