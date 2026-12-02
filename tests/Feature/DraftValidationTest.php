<?php

namespace Tests\Feature;

use App\Livewire\EasyEntry;
use App\Livewire\QuickEntry;
use App\Livewire\TransactionForm;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Services\Warehouse;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DraftValidationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-28 10:00:00', 'Asia/Jakarta'));
        $this->actingAs(User::factory()->create(['role' => 'owner', 'active' => true]));
    }

    public static function goodsForms(): array
    {
        return [
            [QuickEntry::class, 'purchase'], [QuickEntry::class, 'sale'],
            [EasyEntry::class, 'purchase'], [EasyEntry::class, 'sale'],
            [TransactionForm::class, 'purchase'], [TransactionForm::class, 'sale'],
        ];
    }

    #[DataProvider('goodsForms')]
    public function test_a_draft_needs_a_party_and_selected_goods_but_can_wait_for_weight_and_price(string $component, string $type): void
    {
        $party = Party::create(['type' => $type === 'purchase' ? 'farmer' : 'customer', 'name' => 'Nama draft', 'active' => true]);
        $product = Product::create(['name' => 'Sayur draft', 'active' => true]);
        $grade = $product->grades()->create(['name' => 'Utama', 'active' => true]);
        $form = Livewire::test($component, ['type' => $type]);
        $form->call('save', 'draft')->assertHasErrors('form.party_id')->assertNoRedirect();
        $this->assertDatabaseCount('documents', 0);
        $form->set('form.party_id', $party->id)->set('form.items', [])->call('save', 'draft')
            ->assertHasErrors('form.items')->assertNoRedirect();
        $this->assertDatabaseCount('documents', 0);
        $form->set('form.items', [['product_grade_id' => $grade->id, 'quantity' => '', 'price' => '', 'price_reason' => '']])
            ->call('save', 'draft')->assertHasNoErrors();
        $this->assertDatabaseCount('documents', 1);
        $this->assertDatabaseCount('inventory_lots', 0);
        $this->assertDatabaseCount('journal_entries', 0);
    }

    public static function unfinishedTypes(): array
    {
        return [['purchase', 'draft'], ['sale', 'draft'], ['purchase', 'waiting'], ['sale', 'waiting']];
    }

    #[DataProvider('unfinishedTypes')]
    public function test_the_service_rejects_empty_goods_drafts_before_writing_any_records(string $type, string $status): void
    {
        try {
            app(Warehouse::class)->submit(auth()->user(), $type, [
                'operational_date' => '2026-11-28', 'status' => $status, 'idempotency_key' => (string) Str::uuid(),
            ]);
            $this->fail('An empty goods draft must not be saved.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('form.party_id', $error->errors());
            $this->assertArrayHasKey('form.items', $error->errors());
        }
        $this->assertDatabaseCount('documents', 0);
        $this->assertDatabaseCount('daily_closings', 0);
        $this->assertDatabaseCount('journal_entries', 0);
    }
}
