<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Party;
use App\Models\Product;
use App\Models\ProductGrade;
use App\Models\User;
use App\Services\Closing;
use App\Services\PartyStatement;
use App\Services\Warehouse;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class WhatsAppStatementTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Party $farmer;

    private Party $customer;

    private ProductGrade $grade;

    private int $cash;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-28 12:00:00', 'Asia/Jakarta'));
        $this->owner = User::factory()->create(['role' => 'owner', 'active' => true]);
        $this->actingAs($this->owner);
        $this->farmer = Party::create(['name' => 'Petani pesan', 'type' => 'farmer', 'phone' => '081234567890', 'active' => true]);
        $this->customer = Party::create(['name' => 'Toke pesan', 'type' => 'customer', 'phone' => '+62 812-3456-7890', 'active' => true]);
        $product = Product::create(['name' => 'Tomat pesan', 'active' => true]);
        $this->grade = $product->grades()->create(['name' => 'Utama', 'active' => true]);
        $this->cash = DB::table('cash_accounts')->where('active', true)->value('id');
    }

    private function tx(string $type, string $date, array $data): Document
    {
        return app(Warehouse::class)->submit($this->owner, $type, $data + ['operational_date' => $date, 'idempotency_key' => (string) Str::uuid(), 'status' => 'final', 'cash_account_id' => $this->cash]);
    }

    private function purchase(string $date = '2026-11-25', array $data = []): Document
    {
        return $this->tx('purchase', $date, $data + ['party_id' => $this->farmer->id, 'items' => [$this->item('100', '5')], 'weights' => [['product_id' => $this->grade->product_id, 'gross' => '100', 'tare' => '0']]]);
    }

    private function item(string $quantity, string $price): array
    {
        return ['product_grade_id' => $this->grade->id, 'quantity' => $quantity, 'price' => $price, 'price_reason' => 'Harga disepakati'];
    }

    private function sale(): Document
    {
        $this->purchase();

        return $this->tx('sale', '2026-11-25', ['party_id' => $this->customer->id, 'items' => [$this->item('100', '10')], 'paid' => '100']);
    }

    public function test_customer_message_explains_goods_installments_discounts_and_remaining_balance(): void
    {
        $sale = $this->sale();
        $payment = $this->tx('customer_receipt', '2026-11-26', ['party_id' => $this->customer->id, 'amount' => '300', 'deduction' => '200', 'notes' => 'Disepakati karena belum terjual']);
        $result = app(PartyStatement::class)->build($this->customer, '2026-11-25', '2026-11-28');
        $this->assertSame('400.00', $result['closing']['AR_CUSTOMER']);
        foreach ([$sale->number, $payment->number, 'Tomat pesan', '100,000 kg', 'Rp 1.000,00', 'Bayar langsung: Rp 100,00', 'Uang diterima: Rp 300,00', 'Potongan toke: Rp 200,00', 'Sisa tagihan toke: Rp 400,00', 'Disepakati karena belum terjual'] as $text) {
            $this->assertStringContainsString($text, $result['text']);
        }
        $this->assertStringNotContainsString('Petani pesan', $result['text']);
        $this->assertStringContainsString('Penyelesaian nota '.$sale->number.': Rp 500,00', $result['text']);
    }

    public function test_farmer_message_keeps_harvest_rights_and_farmer_debt_separate(): void
    {
        $this->tx('opening', '2026-11-24', ['account_code' => 'CASH', 'amount' => '10000']);
        $advance = $this->tx('advance', '2026-11-25', ['party_id' => $this->farmer->id, 'amount' => '200', 'notes' => 'Beli pupuk cabai']);
        $purchase = $this->purchase('2026-11-25', ['paid' => '100', 'deduction' => '50']);
        $this->tx('farmer_payment', '2026-11-26', ['party_id' => $this->farmer->id, 'amount' => '150']);
        $this->tx('farmer_repayment', '2026-11-27', ['party_id' => $this->farmer->id, 'amount' => '25']);
        $result = app(PartyStatement::class)->build($this->farmer, '2026-11-25', '2026-11-28');
        $this->assertSame('200.00', $result['closing']['AP_FARMER']);
        $this->assertSame('125.00', $result['closing']['AR_FARMER']);
        foreach ([$purchase->number, $advance->number, 'Beli pupuk cabai', 'Potongan kasbon: Rp 50,00', 'Harus dibayar gudang ke petani: Rp 200,00', 'Utang petani ke gudang: Rp 125,00'] as $text) {
            $this->assertStringContainsString($text, $result['text']);
        }
        $this->assertStringNotContainsString('Rp 75,00', $result['text']);
    }

    public function test_period_opening_and_end_balances_ignore_later_payments_and_drafts(): void
    {
        $sale = $this->sale();
        $payment = $this->tx('customer_receipt', '2026-11-27', ['party_id' => $this->customer->id, 'amount' => '300']);
        $this->tx('customer_receipt', '2026-11-28', ['party_id' => $this->customer->id, 'amount' => '100']);
        $draft = $this->tx('customer_receipt', '2026-11-27', ['party_id' => $this->customer->id, 'amount' => '50', 'status' => 'draft']);
        $result = app(PartyStatement::class)->build($this->customer, '2026-11-26', '2026-11-27');
        $this->assertSame('900.00', $result['opening']['AR_CUSTOMER']);
        $this->assertSame('600.00', $result['closing']['AR_CUSTOMER']);
        $this->assertStringContainsString($payment->number, $result['text']);
        $this->assertStringNotContainsString($sale->number.' |', $result['text']);
        $this->assertStringNotContainsString($draft->number, $result['text']);
    }

    public function test_reversal_is_effective_only_from_its_operational_date(): void
    {
        $this->sale();
        $payment = $this->tx('customer_receipt', '2026-11-26', ['party_id' => $this->customer->id, 'amount' => '300', 'deduction' => '200']);
        $correction = $this->tx('reversal', '2026-11-28', ['reference_id' => $payment->id, 'notes' => 'Kesepakatan dikoreksi']);
        $before = app(PartyStatement::class)->build($this->customer, '2026-11-25', '2026-11-27');
        $after = app(PartyStatement::class)->build($this->customer, '2026-11-25', '2026-11-28');
        $this->assertSame('400.00', $before['closing']['AR_CUSTOMER']);
        $this->assertSame('900.00', $after['closing']['AR_CUSTOMER']);
        $this->assertStringNotContainsString($correction->number, $before['text']);
        $this->assertStringContainsString('Koreksi atas '.$payment->number, $after['text']);
    }

    public function test_returns_reduce_customer_balance_and_are_visible_in_message(): void
    {
        $sale = $this->sale();
        $returned = $this->tx('return', '2026-11-26', ['reference_id' => $sale->id, 'items' => [['original_item_id' => $sale->items->sole()->id, 'quantity' => '20']], 'notes' => 'Barang dikembalikan']);
        $result = app(PartyStatement::class)->build($this->customer, '2026-11-25', '2026-11-28');
        $this->assertSame('700.00', $result['closing']['AR_CUSTOMER']);
        $this->assertStringContainsString($returned->number, $result['text']);
        $this->assertStringContainsString('Sayur kembali', $result['text']);
    }

    public function test_farmer_fertilizer_is_included_without_exposing_other_parties(): void
    {
        $vendor = Party::create(['name' => 'Toko rahasia', 'type' => 'vendor']);
        $this->tx('fertilizer', '2026-11-25', ['party_id' => $this->farmer->id, 'related_party_id' => $vendor->id, 'amount' => '200', 'notes' => null]);
        $result = app(PartyStatement::class)->build($this->farmer, '2026-11-25', '2026-11-28');
        $this->assertSame('200.00', $result['closing']['AR_FARMER']);
        $this->assertStringContainsString('Kasbon pupuk', $result['text']);
        $this->assertStringContainsString('Keperluan tidak diisi', $result['text']);
        $this->assertStringNotContainsString('Toke pesan', $result['text']);
    }

    public function test_preview_is_read_only_editable_and_available_for_both_party_types(): void
    {
        $this->sale();
        app(Closing::class)->recover();
        $before = [Document::count(), DB::table('journal_lines')->count(), DB::table('audit_logs')->count()];
        foreach ([$this->farmer, $this->customer] as $party) {
            $preview = $this->get('/buku-besar/'.$party->id.'/whatsapp')->assertOk()->assertSee('Periksa pesan WhatsApp')->assertSee('Salin pesan')->assertSee('Buka WhatsApp')->assertSee('Pesan untuk diperiksa')->assertHeader('Cache-Control');
            $this->assertTrue($preview->headers->hasCacheControlDirective('no-store'));
            $this->assertTrue($preview->headers->hasCacheControlDirective('private'));
        }
        $this->assertSame($before, [Document::count(), DB::table('journal_lines')->count(), DB::table('audit_logs')->count()]);
        $this->assertSame('081234567890', $this->farmer->fresh()->phone);
    }

    public function test_only_owner_and_finance_can_prepare_statements_and_other_party_types_are_rejected(): void
    {
        $url = '/buku-besar/'.$this->farmer->id.'/whatsapp';
        $this->actingAs(User::factory()->create(['role' => 'finance', 'active' => true]))->get($url)->assertOk();
        $this->actingAs(User::factory()->create(['role' => 'warehouse', 'active' => true]))->get($url)->assertForbidden();
        $this->actingAs($this->owner);
        $vendor = Party::create(['name' => 'Toko uji', 'type' => 'vendor']);
        $this->get('/buku-besar/'.$vendor->id.'/whatsapp')->assertNotFound();
        auth()->logout();
        $this->get($url)->assertRedirect('/login');
    }

    public function test_dates_are_validated_and_empty_period_produces_zero_balance(): void
    {
        $url = '/buku-besar/'.$this->customer->id.'/whatsapp';
        $this->get($url.'?from=2026-11-28&to=2026-11-25')->assertSessionHasErrors('to');
        $this->get($url.'?from=2026-11-28&to=2026-11-29')->assertSessionHasErrors('to');
        $this->get($url.'?from=rusak&to=2026-11-28')->assertSessionHasErrors('from');
        $result = app(PartyStatement::class)->build($this->customer, '2026-11-25', '2026-11-28');
        $this->assertSame('0.00', $result['closing']['AR_CUSTOMER']);
        $this->assertStringContainsString('Tidak ada transaksi pada periode ini.', $result['text']);
    }

    public function test_entry_points_are_visible_from_parties_and_collections(): void
    {
        $this->sale();
        foreach ([$this->farmer, $this->customer] as $party) {
            $this->get(route('parties.show', $party))->assertOk()->assertSee('/buku-besar/'.$party->id.'/whatsapp', false);
            $this->get(route('collections', ['direction' => $party->type]))->assertOk()->assertSee('/buku-besar/'.$party->id.'/whatsapp', false);
        }
        $this->get(route('master.index', 'farmers'))->assertOk()->assertSee('Siapkan pesan WhatsApp');
        $this->get(route('master.index', 'customers'))->assertOk()->assertSee('Siapkan pesan WhatsApp');
    }

    public function test_farmer_category_is_shown_even_when_the_optional_reason_is_empty(): void
    {
        $this->tx('opening', '2026-11-25', ['account_code' => 'CASH', 'amount' => '1000']);
        $category = DB::table('categories')->insertGetId(['type' => 'advance', 'name' => 'Beli bibit cabai', 'active' => true]);
        $this->tx('advance', '2026-11-25', ['party_id' => $this->farmer->id, 'category_id' => $category, 'amount' => '200']);
        $result = app(PartyStatement::class)->build($this->farmer, '2026-11-25', '2026-11-28');
        $this->assertStringContainsString('Keperluan: Beli bibit cabai', $result['text']);
        $this->assertStringNotContainsString('Keperluan tidak diisi', $result['text']);
    }

    public function test_fully_paid_sales_cash_refunds_and_their_corrections_are_still_shown(): void
    {
        $this->purchase();
        $sale = $this->tx('sale', '2026-11-25', ['party_id' => $this->customer->id, 'items' => [$this->item('100', '10')], 'paid' => '1000']);
        $returned = $this->tx('return', '2026-11-26', ['reference_id' => $sale->id, 'items' => [['original_item_id' => $sale->items->sole()->id, 'quantity' => '20']], 'notes' => 'Retur setelah lunas']);
        $correction = $this->tx('reversal', '2026-11-28', ['reference_id' => $returned->id, 'notes' => 'Retur dibatalkan']);
        $result = app(PartyStatement::class)->build($this->customer, '2026-11-25', '2026-11-28');
        $this->assertSame('0.00', $result['closing']['AR_CUSTOMER']);
        $this->assertSame(3, $result['count']);
        foreach ([$sale->number, $returned->number, $correction->number, 'Bayar langsung: Rp 1.000,00', 'Uang dikembalikan ke toke: Rp 200,00'] as $text) {
            $this->assertStringContainsString($text, $result['text']);
        }
    }

    public function test_fully_paid_farmer_purchase_is_shown_without_an_unpaid_balance(): void
    {
        $this->tx('opening', '2026-11-25', ['account_code' => 'CASH', 'amount' => '10000', 'party_id' => $this->farmer->id]);
        $purchase = $this->purchase('2026-11-25', ['paid' => '500']);
        $result = app(PartyStatement::class)->build($this->farmer, '2026-11-25', '2026-11-28');
        $this->assertSame(1, $result['count']);
        $this->assertSame('0.00', $result['closing']['AP_FARMER']);
        $this->assertStringContainsString($purchase->number, $result['text']);
        $this->assertStringContainsString('Bayar langsung: Rp 500,00', $result['text']);
    }
}
