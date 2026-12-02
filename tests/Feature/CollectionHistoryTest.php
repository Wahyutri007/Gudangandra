<?php

namespace Tests\Feature;

use App\Livewire\EasyEntry;
use App\Models\Document;
use App\Models\Party;
use App\Models\User;
use App\Services\Collections;
use App\Services\Ledger;
use App\Services\Warehouse;
use App\Support\Decimal;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class CollectionHistoryTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Party $customer;

    private Party $farmer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-12 12:00:00', 'Asia/Jakarta'));
        $this->owner = User::factory()->create(['role' => 'owner', 'active' => true]);
        $this->actingAs($this->owner);
        $this->customer = Party::create(['name' => 'Pembeli riwayat', 'type' => 'customer', 'active' => true]);
        $this->farmer = Party::create(['name' => 'Petani riwayat', 'type' => 'farmer', 'active' => true]);
    }

    private function transaction(string $type, string $date, array $data): Document
    {
        return app(Warehouse::class)->submit($this->owner, $type, $data + [
            'operational_date' => $date,
            'idempotency_key' => (string) Str::uuid(),
            'status' => 'final',
            'cash_account_id' => DB::table('cash_accounts')->value('id'),
            'notes' => 'Pemeriksaan riwayat tagihan',
        ]);
    }

    private function remaining(string $direction, int $party, ?string $through = null): string
    {
        $collections = app(Collections::class);

        return Decimal::sum($collections->invoices($direction, $party, $through)->get()
            ->map(fn ($invoice) => $collections->due($invoice)));
    }

    public function test_later_full_payment_does_not_hide_an_invoice_at_an_earlier_date(): void
    {
        $invoice = $this->transaction('opening', '2026-11-09', [
            'account_code' => 'AR_CUSTOMER', 'party_id' => $this->customer->id, 'amount' => '50000',
        ]);
        $this->transaction('customer_receipt', '2026-11-10', ['party_id' => $this->customer->id, 'amount' => '50000']);
        $this->transaction('opening', '2026-11-11', [
            'account_code' => 'AR_CUSTOMER', 'party_id' => $this->customer->id, 'amount' => '7000',
        ]);

        $invoices = app(Collections::class)->invoices('customer', $this->customer->id, '2026-11-09')->get();
        $this->assertCount(1, $invoices);
        $this->assertSame($invoice->id, $invoices->first()->id);
        $this->assertSame('50000.00', app(Collections::class)->due($invoices->first()));
        $this->assertSame('0.00', $this->remaining('customer', $this->customer->id, '2026-11-10'));
        $this->assertSame('7000.00', $this->remaining('customer', $this->customer->id));
    }

    public function test_payment_and_its_reversal_change_the_balance_only_from_their_own_dates(): void
    {
        $this->transaction('opening', '2026-11-09', [
            'account_code' => 'AR_CUSTOMER', 'party_id' => $this->customer->id, 'amount' => '50000',
        ]);
        $payment = $this->transaction('customer_receipt', '2026-11-10', [
            'party_id' => $this->customer->id, 'amount' => '20000',
        ]);
        $this->transaction('reversal', '2026-11-11', ['reference_id' => $payment->id]);

        foreach (['2026-11-09' => '50000.00', '2026-11-10' => '30000.00', '2026-11-11' => '50000.00'] as $date => $expected) {
            $this->assertSame($expected, $this->remaining('customer', $this->customer->id, $date));
            $this->assertSame($expected, app(Ledger::class)->balance('AR_CUSTOMER', $this->customer->id, through: $date));
        }
        $this->assertSame('50000.00', $this->remaining('customer', $this->customer->id));
    }

    public function test_farmer_rights_at_an_earlier_date_ignore_later_payments(): void
    {
        $this->transaction('opening', '2026-11-09', [
            'account_code' => 'CASH', 'amount' => '50000',
        ]);
        $this->transaction('opening', '2026-11-09', [
            'account_code' => 'AP_FARMER', 'party_id' => $this->farmer->id, 'amount' => '50000',
        ]);
        $this->transaction('farmer_payment', '2026-11-10', ['party_id' => $this->farmer->id, 'amount' => '20000']);

        $this->assertSame('50000.00', $this->remaining('farmer', $this->farmer->id, '2026-11-09'));
        $this->assertSame('30000.00', $this->remaining('farmer', $this->farmer->id, '2026-11-10'));
        $this->assertSame('30000.00', $this->remaining('farmer', $this->farmer->id));
    }

    public function test_reversed_invoice_remains_visible_before_the_correction_date(): void
    {
        $invoice = $this->transaction('opening', '2026-11-09', [
            'account_code' => 'AR_CUSTOMER', 'party_id' => $this->customer->id, 'amount' => '50000',
        ]);
        $this->transaction('reversal', '2026-11-11', ['reference_id' => $invoice->id]);

        $this->assertSame('50000.00', $this->remaining('customer', $this->customer->id, '2026-11-10'));
        $this->assertSame('0.00', $this->remaining('customer', $this->customer->id, '2026-11-11'));
        $this->assertSame('0.00', $this->remaining('customer', $this->customer->id));
    }

    public function test_draft_correction_does_not_remove_an_unpaid_invoice(): void
    {
        $invoice = $this->transaction('opening', '2026-11-09', [
            'account_code' => 'AR_CUSTOMER', 'party_id' => $this->customer->id, 'amount' => '50000',
        ]);
        $this->transaction('reversal', '2026-11-10', ['reference_id' => $invoice->id, 'status' => 'draft']);

        $this->assertSame('50000.00', $this->remaining('customer', $this->customer->id, '2026-11-10'));
        $this->assertSame('50000.00', $this->remaining('customer', $this->customer->id));
        $this->assertSame('final', $invoice->fresh()->status);
        $this->assertSame(1, DB::table('journal_entries')->count());
    }

    public function test_payment_form_uses_the_historical_invoice_balance_when_the_date_changes(): void
    {
        $this->transaction('opening', '2026-11-09', [
            'account_code' => 'AR_CUSTOMER', 'party_id' => $this->customer->id, 'amount' => '50000',
        ]);
        $this->transaction('customer_receipt', '2026-11-10', ['party_id' => $this->customer->id, 'amount' => '20000']);

        Livewire::test(EasyEntry::class, ['type' => 'customer_receipt'])
            ->call('chooseParty', $this->customer->id)->assertSet('form.amount', '30000.00')
            ->set('form.operational_date', '2026-11-09')->assertSet('form.amount', '50000.00')
            ->call('goToStep', 3)->assertHasNoErrors()->assertSet('wizardStep', 3);
        $this->assertSame(2, Document::count());
        $this->assertSame('20000.00', app(Ledger::class)->balance('CASH'));
        $this->assertSame('30000.00', app(Ledger::class)->balance('AR_CUSTOMER', $this->customer->id));
    }
}
