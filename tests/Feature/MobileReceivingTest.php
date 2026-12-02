<?php

namespace Tests\Feature;

use App\Livewire\QuickEntry;
use App\Models\Document;
use App\Models\FarmerCrop;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Services\DailyPrices;
use App\Services\FarmerCrops;
use App\Services\Warehouse;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class MobileReceivingTest extends TestCase
{
    use RefreshDatabase;

    private Party $farmer;

    private Product $product;

    private int $gradeA;

    private int $gradeB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-28 10:00:00', 'Asia/Jakarta'));
        $this->actingAs(User::factory()->create(['role' => 'owner', 'active' => true]));
        $this->farmer = Party::create(['name' => 'Petani HP', 'type' => 'farmer', 'active' => true]);
        $this->product = Product::create(['name' => 'Tomat HP', 'active' => true]);
        $this->gradeA = $this->product->grades()->create(['name' => 'A', 'active' => true])->id;
        $this->product->grades()->create(['name' => 'Arsip', 'active' => false]);
        $this->gradeB = $this->product->grades()->create(['name' => 'B', 'active' => true])->id;
    }

    private function prices(string $first = '5000', string $second = '4000'): void
    {
        app(DailyPrices::class)->save(auth()->user(), '2026-11-28', [
            $this->gradeA => ['buy' => $first], $this->gradeB => ['buy' => $second],
        ]);
    }

    public function test_purchase_cards_only_ask_for_grade_and_weight_without_price_or_harvest_inputs(): void
    {
        $this->prices();
        $form = Livewire::test(QuickEntry::class, ['type' => 'purchase'])
            ->call('chooseParty', $this->farmer->id)->call('selectProduct', $this->product->id)
            ->assertSee('Tambah kualitas')->assertSee('Tambah sayur')->assertSee('Harga otomatis')
            ->assertDontSee('Panen ke')->assertDontSee('Nomor panen');

        $this->assertStringNotContainsString('wire:model.live.debounce.250ms="form.items.0.price"', $form->html());
        $this->assertStringNotContainsString('form.items.0.harvest_number', $form->html());
        $this->assertStringContainsString('data-testid="receiving-product-'.$this->product->id.'"', $form->html());
    }

    public function test_adding_grade_uses_the_next_unused_active_grade_and_preserves_existing_values(): void
    {
        $this->prices();
        $other = Product::create(['name' => 'Kol HP', 'active' => true]);
        $otherGrade = $other->grades()->create(['name' => 'A', 'active' => true]);
        Livewire::test(QuickEntry::class, ['type' => 'purchase'])
            ->call('chooseParty', $this->farmer->id)->call('selectProduct', $this->product->id)
            ->set('form.items.0.quantity', '12,5')->call('selectProduct', $this->product->id, true)
            ->assertCount('form.items', 2)->assertSet('form.items.0.product_grade_id', $this->gradeA)
            ->assertSet('form.items.1.product_grade_id', $this->gradeB)->assertSet('form.items.0.quantity', '12,5')
            ->set('form.items.1.quantity', '3')->call('selectProduct', $this->product->id, true)
            ->assertCount('form.items', 2)->call('selectProduct', $other->id)
            ->assertCount('form.items', 3)->assertSet('form.items.2.product_grade_id', $otherGrade->id)
            ->assertSet('form.items.0.quantity', '12,5')->assertSet('form.items.1.quantity', '3')
            ->assertSet('form.party_id', $this->farmer->id)->assertSet('form.operational_date', '2026-11-28');
    }

    public function test_new_purchase_rows_always_save_the_latest_central_grade_prices(): void
    {
        $this->prices();
        $form = Livewire::test(QuickEntry::class, ['type' => 'purchase'])
            ->call('chooseParty', $this->farmer->id)->call('selectProduct', $this->product->id)
            ->set('form.items.0.quantity', '2')->set('form.items.0.price', '1')
            ->call('selectProduct', $this->product->id, true)->set('form.items.1.quantity', '3');
        $this->prices('5500', '4500');
        $form->set('form.items.0.price_mode', 'custom')->set('form.items.0.price', '1')
            ->set('form.items.0.price_mode', 'custom')->call('save', 'final')->assertHasNoErrors();
        $document = Document::firstOrFail();
        $this->assertSame('24500.00', $document->total);
        $this->assertSame(['5500.00', '4500.00'], $document->items->pluck('price')->all());
        $this->assertSame('2026-11-28', $document->operational_date->toDateString());
    }

    public function test_new_purchases_cannot_enable_a_special_price_and_can_restore_central_prices(): void
    {
        $this->prices();
        Livewire::test(QuickEntry::class, ['type' => 'purchase'])->call('selectProduct', $this->product->id)
            ->call('useSpecialPrice', 0)->assertForbidden();
        Livewire::test(QuickEntry::class, ['type' => 'purchase'])->call('selectProduct', $this->product->id)
            ->set('form.items.0.price_mode', 'custom')->call('useDailyPrice', 0)
            ->assertSet('form.items.0.price_mode', 'daily')->assertSet('form.items.0.price', '5000.00');
    }

    public function test_a_backdated_price_update_refreshes_an_inherited_price_and_preserves_the_weight(): void
    {
        app(DailyPrices::class)->save(auth()->user(), '2026-11-27', [$this->gradeA => ['buy' => '5000']]);
        $form = Livewire::test(QuickEntry::class, ['type' => 'purchase'])->call('selectProduct', $this->product->id)
            ->set('form.items.0.quantity', '12,5')->assertSet('form.items.0.price', '5000.00');
        app(DailyPrices::class)->save(auth()->user(), '2026-11-27', [$this->gradeA => ['buy' => '5500']]);
        $form->dispatch('daily-prices-updated', date: '2026-11-27')
            ->assertSet('form.items.0.price', '5500.00')->assertSet('form.items.0.quantity', '12,5');
    }

    public function test_missing_central_price_directs_the_user_to_harga_sayur_without_posting(): void
    {
        Livewire::test(QuickEntry::class, ['type' => 'purchase'])
            ->call('chooseParty', $this->farmer->id)->call('selectProduct', $this->product->id)
            ->set('form.items.0.quantity', '2')->call('save', 'final')
            ->assertHasErrors('form.items.0.price')->assertSee('Harga sayur');
        $this->assertDatabaseCount('documents', 0);
        $this->assertDatabaseCount('inventory_lots', 0);
    }

    public function test_an_old_custom_draft_keeps_its_saved_price_and_internal_harvest_metadata(): void
    {
        $this->prices();
        $draft = app(Warehouse::class)->submit(auth()->user(), 'purchase', [
            'status' => 'draft', 'operational_date' => '2026-11-28', 'party_id' => $this->farmer->id,
            'idempotency_key' => (string) Str::uuid(),
            'items' => [['product_grade_id' => $this->gradeA, 'quantity' => '2', 'price' => '5300',
                'price_reason' => 'Harga nota lama', 'harvest_number' => 3]],
        ]);
        Livewire::test(QuickEntry::class, ['type' => 'purchase', 'documentId' => $draft->id])
            ->assertSet('form.items.0.price', '5300')->assertSet('form.items.0.harvest_number', 3)
            ->call('refreshDailyPrices')->assertSet('form.items.0.price', '5300')
            ->call('save', 'final')->assertHasNoErrors();
        $this->assertSame('10600.00', $draft->fresh()->total);
        $this->assertSame(3, $draft->fresh()->items->first()->harvest_number);
    }

    public function test_new_receipts_use_dates_and_daily_summary_instead_of_invented_harvest_numbers(): void
    {
        $this->prices();
        foreach (['2026-11-28', '2026-11-29'] as $date) {
            $this->travelTo(Carbon::parse($date.' 10:00', 'Asia/Jakarta'));
            Livewire::test(QuickEntry::class, ['type' => 'purchase'])->call('chooseParty', $this->farmer->id)
                ->call('selectProduct', $this->product->id)->set('form.items.0.quantity', '2')
                ->call('save', 'final')->assertHasNoErrors();
        }
        $this->assertSame([null, null], Document::with('items')->get()->flatMap->items->pluck('harvest_number')->all());
        $summary = app(FarmerCrops::class)->summary(FarmerCrop::where('party_id', $this->farmer->id)->firstOrFail());
        $this->assertSame(2, $summary['days']->count());
        $this->assertSame(['2026-11-28', '2026-11-29'], $summary['days']->pluck('operational_date')->all());
        $this->assertSame('4.000', $summary['quantity']);
    }
}
