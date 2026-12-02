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

class ReceivingWeightsTest extends TestCase
{
    use RefreshDatabase;

    private Party $farmer;

    private Product $tomato;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-28 10:00:00', 'Asia/Jakarta'));
        $owner = User::factory()->create(['role' => 'owner', 'active' => true]);
        $this->actingAs($owner);
        app(Catalog::class)->prepare($owner);
        $this->farmer = Party::create(['type' => 'farmer', 'name' => 'Petani timbang', 'active' => true]);
        $this->tomato = Product::where('name', 'Tomat')->firstOrFail();
        app(DailyPrices::class)->save($owner, '2026-11-28', [$this->tomato->grades->first()->id => ['buy' => '5000']]);
    }

    private function purchase()
    {
        return Livewire::test(QuickEntry::class, ['type' => 'purchase'])
            ->call('chooseParty', $this->farmer->id)->call('selectProduct', $this->tomato->id)
            ->set('form.items.0.product_grade_id', $this->tomato->grades->first()->id)
            ->set('form.items.0.price', '5000');
    }

    public function test_net_mode_is_the_default_and_uses_the_entered_weight_directly(): void
    {
        $this->purchase()->assertSet('form.items.0.weight_mode', 'net')
            ->set('form.items.0.quantity', '95,125')->call('save', 'final')->assertHasNoErrors();
        $document = Document::firstOrFail();
        $this->assertSame('95.125', $document->weighings->first()->net);
        $this->assertSame('0.000', $document->weighings->first()->tare);
        $this->assertSame('475625.00', $document->total);
    }

    public function test_gross_weight_can_be_saved_then_completed_before_posting_net_stock_and_value(): void
    {
        $this->purchase()->set('form.items.0.weight_mode', 'gross')->set('form.items.0.gross_quantity', '100,250')
            ->call('save', 'final')->assertHasErrors('form.items.0.quantity')->assertNoRedirect();
        $this->assertDatabaseCount('documents', 0);
        $this->purchase()->set('form.items.0.weight_mode', 'gross')->set('form.items.0.gross_quantity', '100,250')
            ->call('save', 'draft')->assertHasNoErrors();
        $draft = Document::firstOrFail();
        $this->assertSame('gross', $draft->payload['items'][0]['weight_mode']);
        $this->assertSame('100,250', $draft->payload['items'][0]['gross_quantity']);
        $this->assertDatabaseCount('inventory_lots', 0);
        $this->assertDatabaseCount('journal_entries', 0);

        Livewire::test(QuickEntry::class, ['type' => 'purchase', 'documentId' => $draft->id])
            ->assertSet('form.items.0.weight_mode', 'gross')->assertSet('form.items.0.gross_quantity', '100,250')
            ->set('form.items.0.quantity', '95,125')->assertSee('5,125 kg')
            ->call('refreshDailyPrices')->assertSet('form.items.0.quantity', '95,125')
            ->call('save', 'final')->assertHasNoErrors()->assertNoRedirect();
        $document = $draft->fresh();
        $this->assertSame('475625.00', $document->total);
        $this->assertSame('475625.00', app(Ledger::class)->outstanding($document));
        $this->assertSame('95.125', InventoryLot::firstOrFail()->remaining_quantity);
        $weight = $document->weighings->first();
        $this->assertSame('100.250', $weight->gross);
        $this->assertSame('5.125', $weight->tare);
        $this->assertSame('95.125', $weight->net);
        $this->assertDatabaseCount('documents', 1);
    }

    public static function invalidWeights(): array
    {
        return [
            'missing gross' => ['', '5', 'gross_quantity'],
            'missing net' => ['10', '', 'quantity'],
            'zero gross' => ['0', '5', 'gross_quantity'],
            'zero net' => ['10', '0', 'quantity'],
            'net exceeds gross' => ['10', '11', 'quantity'],
            'negative gross' => ['-10', '5', 'gross_quantity'],
            'negative net' => ['10', '-5', 'quantity'],
            'too many decimals' => ['10,1234', '5', 'gross_quantity'],
            'invalid number' => ['abc', '5', 'gross_quantity'],
            'malformed gross field' => [['10'], '5', 'gross_quantity'],
        ];
    }

    #[DataProvider('invalidWeights')]
    public function test_gross_mode_rejects_invalid_weights_without_posting(mixed $gross, string $net, string $field): void
    {
        $this->purchase()->set('form.items.0.weight_mode', 'gross')
            ->set('form.items.0.gross_quantity', $gross)->set('form.items.0.quantity', $net)
            ->call('save', 'final')->assertHasErrors('form.items.0.'.$field);
        $this->assertDatabaseCount('documents', 0);
        $this->assertDatabaseCount('inventory_lots', 0);
        $this->assertDatabaseCount('journal_entries', 0);
    }

    public function test_equal_gross_and_net_are_valid_and_mode_changes_do_not_reuse_gross_as_net(): void
    {
        $form = $this->purchase()->set('form.items.0.quantity', '20')
            ->set('form.items.0.weight_mode', 'gross')->assertSet('form.items.0.quantity', '')
            ->set('form.items.0.gross_quantity', '10')->set('form.items.0.quantity', '10')
            ->assertSee('0,000 kg')->set('form.items.0.weight_mode', 'net')
            ->assertSet('form.items.0.gross_quantity', '')->assertSet('form.items.0.quantity', '10');
        $form->set('form.items.0.weight_mode', 'gross')->set('form.items.0.gross_quantity', '10')
            ->set('form.items.0.quantity', '10')->call('save', 'final')->assertHasNoErrors();
        $this->assertSame('0.000', Document::first()->weighings->first()->tare);
    }

    public function test_mixed_modes_and_grades_keep_their_net_quantities_and_aggregate_gross_correctly(): void
    {
        $second = $this->tomato->grades()->create(['name' => 'Pilihan timbang', 'active' => true]);
        app(DailyPrices::class)->save(auth()->user(), '2026-11-28', [$second->id => ['buy' => '4000']]);
        $this->purchase()->set('form.items.0.weight_mode', 'gross')->set('form.items.0.gross_quantity', '10')
            ->set('form.items.0.quantity', '9')->call('selectProduct', $this->tomato->id, true)
            ->set('form.items.1.quantity', '2')->set('form.items.1.price', '4000')
            ->call('save', 'final')->assertHasNoErrors();
        $document = Document::firstOrFail();
        $this->assertSame('53000.00', $document->total);
        $this->assertEqualsCanonicalizing(['9.000', '2.000'], InventoryLot::pluck('quantity')->all());
        $this->assertSame('12.000', $document->weighings->first()->gross);
        $this->assertSame('1.000', $document->weighings->first()->tare);
        $this->assertSame('11.000', $document->weighings->first()->net);
    }

    public function test_gross_mode_pays_only_the_net_value(): void
    {
        $cash = DB::table('cash_accounts')->value('id');
        app(Warehouse::class)->submit(auth()->user(), 'opening', [
            'operational_date' => '2026-11-28', 'idempotency_key' => (string) Str::uuid(),
            'status' => 'final', 'account_code' => 'CASH', 'cash_account_id' => $cash, 'amount' => '1000000',
        ]);
        $this->purchase()->set('form.items.0.weight_mode', 'gross')->set('form.items.0.gross_quantity', '12')
            ->set('form.items.0.quantity', '10')->set('paymentChoice', 'now')
            ->call('save', 'final')->assertHasNoErrors();
        $document = Document::where('type', 'purchase')->firstOrFail();
        $this->assertSame('2.000', $document->weighings->first()->tare);
        $this->assertSame('50000.00', $document->paid);
        $this->assertSame('950000.00', app(Ledger::class)->balance('CASH', cash: $cash));
    }

    public function test_legacy_drafts_default_to_net_and_unknown_weight_modes_are_rejected(): void
    {
        $this->purchase()->set('form.items.0.quantity', '3')->call('save', 'draft')->assertHasNoErrors();
        $draft = Document::firstOrFail();
        $payload = $draft->payload;
        unset($payload['items'][0]['weight_mode'], $payload['items'][0]['gross_quantity']);
        $draft->update(['payload' => $payload]);
        Livewire::test(QuickEntry::class, ['type' => 'purchase', 'documentId' => $draft->id])
            ->assertSet('form.items.0.weight_mode', 'net')->set('form.items.0.weight_mode', 'invalid')
            ->call('save', 'final')->assertHasErrors('form.items.0.weight_mode');
        $this->assertDatabaseCount('inventory_lots', 0);
        Livewire::test(QuickEntry::class, ['type' => 'purchase', 'documentId' => $draft->id])
            ->call('save', 'final')->assertHasNoErrors();
        $this->assertSame(0, bccomp((string) InventoryLot::firstOrFail()->quantity, '3.000', 3));
    }

    public function test_an_already_open_livewire_form_without_weight_metadata_can_still_save_as_net(): void
    {
        $form = $this->purchase()->set('form.items.0.quantity', '3');
        $items = $form->get('form.items');
        unset($items[0]['weight_mode'], $items[0]['gross_quantity']);
        $form->set('form.items', $items)->call('save', 'final')->assertHasNoErrors();
        $this->assertSame('3.000', Document::firstOrFail()->weighings->first()->net);
    }
}
