<?php

namespace Tests\Feature;

use App\Livewire\EasyEntry;
use App\Livewire\QuickEntry;
use App\Livewire\TransactionForm;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Services\Catalog;
use App\Services\DailyPrices;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Vite;
use Livewire\Livewire;
use Tests\TestCase;

class ReactiveWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_primary_navigation_uses_livewire_instead_of_a_new_document(): void
    {
        $owner = User::factory()->create(['role' => 'owner', 'active' => true]);
        $this->actingAs($owner)->get(route('dashboard'))->assertOk()->assertSee('wire:navigate', false);
    }

    public function test_hot_assets_do_not_force_a_document_reload_after_a_vite_update(): void
    {
        $owner = User::factory()->create(['role' => 'owner', 'active' => true]);
        $vite = app(Vite::class);
        $original = $vite->hotFile();
        $hotFile = tempnam(sys_get_temp_dir(), 'warehouse-vite-');
        file_put_contents($hotFile, 'http://127.0.0.1:5173');
        try {
            $vite->useHotFile($hotFile);
            $this->actingAs($owner)->get(route('dashboard'))->assertOk()
                ->assertSee('http://127.0.0.1:5173/@vite/client', false)
                ->assertDontSee('data-navigate-track="reload"', false);
        } finally {
            $vite->useHotFile($original);
            unlink($hotFile);
        }
    }

    public function test_other_livewire_forms_navigate_to_the_saved_note_without_a_new_document(): void
    {
        $owner = User::factory()->create(['role' => 'owner', 'active' => true]);
        $this->actingAs($owner);
        $farmer = Party::create(['type' => 'farmer', 'name' => 'Petani navigasi', 'active' => true]);
        $product = Product::create(['name' => 'Sayur navigasi', 'active' => true]);
        $grade = $product->grades()->create(['name' => 'Utama', 'active' => true]);
        foreach ([EasyEntry::class, TransactionForm::class] as $component) {
            $form = Livewire::test($component, ['type' => 'purchase'])
                ->set('form.party_id', $farmer->id)->set('form.items', [['product_grade_id' => $grade->id, 'quantity' => '', 'price' => '', 'price_reason' => '']])
                ->call('save', 'draft')->assertHasNoErrors()->assertRedirect();
            $this->assertTrue($form->effects['redirectUsingNavigate'] ?? false);
        }
        $this->assertDatabaseCount('journal_entries', 0);
    }

    public function test_sale_workspace_polls_for_live_data_and_keeps_an_in_progress_custom_price(): void
    {
        $this->travelTo(Carbon::parse('2026-11-28 10:00:00', 'Asia/Jakarta'));
        $owner = User::factory()->create(['role' => 'owner', 'active' => true]);
        $this->actingAs($owner);
        app(Catalog::class)->prepare($owner);
        $customer = Party::create(['type' => 'customer', 'name' => 'Pembeli langsung', 'active' => true]);
        $product = Product::where('name', 'Tomat')->firstOrFail();
        $grade = $product->grades->first()->id;
        $form = Livewire::test(QuickEntry::class, ['type' => 'sale'])
            ->assertSee('wire:poll.5s.visible="refreshDailyPrices"', false)
            ->call('chooseParty', $customer->id)->call('selectProduct', $product->id)
            ->set('form.items.0.quantity', '12,5')->set('form.items.0.price', '5300');

        app(DailyPrices::class)->save($owner, '2026-11-28', [$grade => ['buy' => '5100', 'sell' => '7000']]);
        $form->call('refreshDailyPrices')->assertSet('form.items.0.quantity', '12,5')
            ->assertSet('form.items.0.price', '5300')->assertSet('form.party_id', $customer->id);
        $this->assertDatabaseCount('documents', 0);
        $this->assertDatabaseCount('journal_entries', 0);
    }
}
