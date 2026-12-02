<?php

namespace Tests\Feature;

use App\Livewire\EasyEntry;
use App\Livewire\QuickEntry;
use App\Livewire\TransactionForm;
use App\Models\Document;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Services\Ledger;
use App\Services\Warehouse;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UnscheduledPaymentsTest extends TestCase
{
    use RefreshDatabase;

    public static function draftForms(): array
    {
        return [
            'terima cepat' => [QuickEntry::class, 'purchase'],
            'kirim cepat' => [QuickEntry::class, 'sale'],
            'terima bertahap' => [EasyEntry::class, 'purchase'],
            'kirim bertahap' => [EasyEntry::class, 'sale'],
            'terima rinci' => [TransactionForm::class, 'purchase'],
            'kirim rinci' => [TransactionForm::class, 'sale'],
        ];
    }

    #[DataProvider('draftForms')]
    public function test_resuming_an_old_draft_keeps_partial_payment_but_drops_the_hidden_schedule(string $component, string $type): void
    {
        $this->travelTo(Carbon::parse('2026-11-28 12:00:00', 'Asia/Jakarta'));
        $owner = User::factory()->create(['role' => 'owner', 'active' => true]);
        $this->actingAs($owner);
        $farmer = Party::create(['name' => 'Petani pembayaran', 'type' => 'farmer', 'active' => true]);
        $customer = Party::create(['name' => 'Toke pembayaran', 'type' => 'customer', 'active' => true, 'collection_plan' => 'three_deliveries']);
        $product = Product::create(['name' => 'Tomat pembayaran', 'active' => true]);
        $grade = $product->grades()->create(['name' => 'Utama', 'active' => true]);
        $cash = DB::table('cash_accounts')->value('id');
        $warehouse = app(Warehouse::class);
        $base = ['operational_date' => '2026-11-28', 'cash_account_id' => $cash, 'status' => 'final'];
        $warehouse->submit($owner, 'opening', $base + ['idempotency_key' => (string) Str::uuid(), 'account_code' => 'CASH', 'amount' => '50000']);
        $warehouse->submit($owner, 'purchase', $base + ['idempotency_key' => (string) Str::uuid(), 'party_id' => $farmer->id,
            'items' => [['product_grade_id' => $grade->id, 'quantity' => '10', 'price' => '5000', 'price_reason' => 'Harga disepakati']],
            'weights' => [['product_id' => $product->id, 'gross' => '10', 'tare' => '0']]]);
        $draft = $warehouse->submit($owner, $type, array_replace($base, ['status' => 'draft', 'idempotency_key' => (string) Str::uuid(), 'party_id' => $type === 'purchase' ? $farmer->id : $customer->id,
            'entry_mode' => 'simple', 'payment_choice' => 'part', 'paid' => '2500', 'collection_plan' => 'date', 'due_date' => '2026-11-29',
            'items' => [['product_grade_id' => $grade->id, 'quantity' => '2', 'price' => '5000', 'price_reason' => 'Harga disepakati']],
            'weights' => [['product_id' => $product->id, 'gross' => '2', 'tare' => '0']]]));

        $form = Livewire::test($component, ['type' => $type, 'documentId' => $draft->id])->assertSet('form.paid', '2500');
        if ($component !== TransactionForm::class) {
            $form->assertSet('paymentChoice', 'part');
        }
        if ($component === EasyEntry::class) {
            $form->call('goToStep', 4)->assertHasNoErrors()->assertSee('Bayar nanti')->assertSee('Bayar sebagian')->assertSee('Lunas')
                ->assertDontSee('Kapan uang akan dijemput?')->assertDontSee('Tanggal janji bayar');
            $form->assertDontSee('Uang dari')->assertDontSee('Uang masuk ke');
        }
        $form->call('save', 'final')->assertHasNoErrors();
        $saved = $draft->fresh();
        $this->assertSame('2500.00', $saved->paid);
        $this->assertSame('7500.00', app(Ledger::class)->outstanding($saved));
        $this->assertNull($saved->collection_plan);
        $this->assertNull($saved->due_date);
        $this->assertSame(1, Document::whereKey($draft->id)->count());
    }
}
