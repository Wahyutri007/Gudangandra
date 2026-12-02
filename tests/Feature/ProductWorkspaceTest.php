<?php

namespace Tests\Feature;

use App\Livewire\DailyPriceSettings;
use App\Livewire\ProductWorkspace;
use App\Models\DailyClosing;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Services\Catalog;
use App\Services\DailyPrices;
use App\Services\ProductCatalog;
use App\Services\Warehouse;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class ProductWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    private Product $tomato;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-28 10:00:00', 'Asia/Jakarta'));
        $this->owner = User::factory()->create(['role' => 'owner', 'active' => true]);
        $this->actingAs($this->owner);
        app(Catalog::class)->prepare($this->owner);
        $this->tomato = Product::where('name', 'Tomat')->firstOrFail();
    }

    private function workspace()
    {
        return Livewire::test(ProductWorkspace::class, ['productId' => $this->tomato->id]);
    }

    public function test_product_and_grade_routes_share_the_workspace_and_prices_have_a_bulk_board(): void
    {
        foreach (['products', 'grades'] as $kind) {
            $this->get(route('master.index', $kind))->assertOk()->assertSee('data-testid="product-workspace"', false);
        }
        $this->get(route('master.index', 'prices'))->assertOk()->assertSeeLivewire(DailyPriceSettings::class)->assertSee('Simpan perubahan');
        $grade = $this->tomato->grades->first();
        $this->get(route('master.edit', ['grades', $grade->id]))->assertOk()->assertSee('data-selected-product="'.$this->tomato->id.'"', false);
    }

    public function test_product_grades_and_both_prices_are_created_with_one_save(): void
    {
        Livewire::test(ProductWorkspace::class)->call('newProduct')->set('details.name', 'Sayur satu layar')
            ->set('grades.0.buy', '5000,50')->set('grades.0.sell', '7000')
            ->call('addGrade')->set('grades.2.name', 'Pilihan')->set('grades.2.buy', '6000')
            ->call('save')->assertHasNoErrors()->assertNoRedirect()->assertSee('Tersimpan');
        $product = Product::where('name', 'Sayur satu layar')->firstOrFail();
        $this->assertCount(3, $product->grades);
        $this->assertDatabaseHas('price_histories', ['product_grade_id' => $product->grades->firstWhere('name', 'A')->id, 'side' => 'buy', 'price' => '5000.50']);
        $this->assertDatabaseCount('journal_entries', 0);
    }

    public function test_existing_grades_and_product_details_are_edited_inline(): void
    {
        $grade = $this->tomato->grades->first();
        $this->workspace()->set('details.aging_days', '5')->set('grades.0.name', 'Bagus')
            ->set('grades.0.sell', '7500')->call('save')->assertHasNoErrors()->assertNoRedirect()
            ->assertSet('productId', $this->tomato->id);
        $this->assertSame(5, (int) $this->tomato->fresh()->aging_days);
        $this->assertSame('Bagus', $grade->fresh()->name);
    }

    public function test_unsaved_inputs_are_kept_when_switching_product_or_date(): void
    {
        $other = Product::where('id', '!=', $this->tomato->id)->firstOrFail();
        $this->workspace()->set('grades.0.buy', '5000')->call('selectProduct', $other->id)
            ->assertSet('productId', $this->tomato->id)->assertSet('grades.0.buy', '5000')
            ->set('date', '2026-11-27')->assertSet('date', '2026-11-28')->assertSet('grades.0.buy', '5000')
            ->call('cancelChanges')->call('selectProduct', $other->id)->assertSet('productId', $other->id);
    }

    public function test_a_foreign_grade_id_cannot_be_edited_through_the_selected_product(): void
    {
        $foreign = Product::where('id', '!=', $this->tomato->id)->firstOrFail()->grades->first();
        $this->workspace()->set('grades.0.id', $foreign->id)->set('grades.0.name', 'Diganti')
            ->call('save')->assertHasErrors('grades');
        $this->assertNotSame('Diganti', $foreign->fresh()->name);
    }

    public function test_invalid_or_closed_day_prices_roll_back_product_and_grade_changes(): void
    {
        $this->workspace()->set('details.name', 'Nama tidak jadi')->set('grades.0.buy', 'abc')
            ->call('save')->assertHasErrors();
        $this->assertSame('Tomat', $this->tomato->fresh()->name);
        DailyClosing::create(['operational_date' => '2026-11-28', 'status' => 'manual']);
        $this->workspace()->set('grades.0.name', 'Tidak jadi')->set('grades.0.buy', '5000')
            ->call('save')->assertHasErrors();
        $this->assertNotSame('Tidak jadi', $this->tomato->grades->first()->fresh()->name);
    }

    public function test_concurrent_price_editors_cannot_overwrite_a_changed_price(): void
    {
        $grade = $this->tomato->grades->first();
        app(DailyPrices::class)->save($this->owner, '2026-11-28', [$grade->id => ['buy' => '5000']]);
        $editor = $this->workspace()->set('grades.0.buy', '5200');
        app(DailyPrices::class)->save($this->owner, '2026-11-28', [$grade->id => ['buy' => '5100']]);
        $editor->call('save')->assertHasErrors();
        $this->assertSame(0, bccomp('5100', app(Warehouse::class)->price($grade->id, '2026-11-28', 'buy'), 2));
    }

    public function test_legacy_finance_has_admin_access_to_prices_and_catalog_while_cashiers_are_denied(): void
    {
        $finance = User::factory()->create(['role' => 'finance', 'active' => true]);
        $this->actingAs($finance)->get(route('master.index', 'prices'))->assertOk();
        $this->workspace()->set('grades.0.sell', '8000')->call('save')->assertHasNoErrors();
        $this->workspace()->set('details.name', 'Tomat admin')->call('save')->assertHasNoErrors();
        $this->assertDatabaseHas('products', ['id' => $this->tomato->id, 'name' => 'Tomat admin']);
        $this->workspace()->call('addGrade')->assertHasNoErrors();
        $warehouse = User::factory()->create(['role' => 'warehouse', 'active' => true]);
        $this->actingAs($warehouse)->get(route('master.index', 'products'))->assertForbidden();
    }

    public function test_catalog_rejects_customer_price_rules(): void
    {
        $customer = Party::create(['name' => 'Toke khusus', 'type' => 'customer', 'active' => true]);
        $grade = $this->tomato->grades->first();
        $this->workspace()->set('grades.0.sell', '7000')->call('save')->assertHasNoErrors();
        $workspace = $this->workspace();
        $input = ['date' => '2026-11-28', 'customer_id' => $customer->id, 'details' => $workspace->get('details'), 'grades' => $workspace->get('grades')];
        $input['grades'][0]['sell'] = '7800';
        try {
            app(ProductCatalog::class)->save($this->owner, $this->tomato->id, $input, $workspace->get('original'));
            $this->fail('Harga khusus harus ditentukan pada nota penjualan.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('customer_id', $error->errors());
        }
        $this->assertDatabaseHas('price_histories', ['product_grade_id' => $grade->id, 'party_id' => null, 'side' => 'sell', 'price' => '7000']);
        $this->assertSame(0, DB::table('price_histories')->whereNotNull('party_id')->count());
    }

    public function test_an_image_is_stored_with_the_product_without_leaving_the_page(): void
    {
        Storage::fake('local');
        $this->workspace()->set('photo', UploadedFile::fake()->image('sayur.png'))
            ->call('save')->assertHasNoErrors()->assertNoRedirect();
        Storage::disk('local')->assertExists($this->tomato->fresh()->image_path);
    }

    public function test_the_catalog_can_open_the_selected_product_and_return_to_the_list(): void
    {
        $workspace = Livewire::test(ProductWorkspace::class)->assertSet('editing', false);
        $selected = $workspace->get('productId');
        $workspace->call('selectProduct', $selected)->assertSet('editing', true)->assertDispatched('catalog-editor-opened')
            ->call('showList')->assertSet('editing', false)->assertSet('productId', $selected)
            ->call('newProduct')->assertSet('editing', true)->assertSet('productId', null);
        Livewire::test(ProductWorkspace::class, ['gradeId' => $this->tomato->grades->first()->id])
            ->assertSet('editing', true)->assertSet('productId', $this->tomato->id);
    }

    public function test_browsing_the_list_preserves_unsaved_values_and_reopens_a_warning_in_the_editor(): void
    {
        $other = Product::where('id', '!=', $this->tomato->id)->firstOrFail();
        $this->workspace()->set('grades.0.sell', '7350')->call('showList')->assertSet('editing', false)
            ->call('selectProduct', $other->id)->assertSet('editing', true)->assertSet('warning', true)
            ->assertSet('productId', $this->tomato->id)->assertSet('grades.0.sell', '7350')
            ->call('cancelChanges')->call('selectProduct', $other->id)->assertSet('productId', $other->id);
    }

    public function test_adding_a_grade_identifies_the_new_input_for_keyboard_focus(): void
    {
        $this->workspace()->call('addGrade')->assertDispatched('catalog-grade-added', index: 1)
            ->assertSet('grades.1.name', '');
    }

    public function test_catalog_preparation_reveals_unsaved_changes_after_returning_to_the_list(): void
    {
        $this->workspace()->set('grades.0.sell', '7350')->call('showList')->assertSet('editing', false)
            ->call('prepareCatalog')->assertSet('editing', true)->assertSet('warning', true)
            ->assertDispatched('catalog-editor-opened', focusName: false)
            ->assertSet('productId', $this->tomato->id)->assertSet('grades.0.sell', '7350');

        $this->workspace()->set('grades.0.sell', '7350')->call('showList')->call('newProduct')
            ->assertSet('editing', true)->assertDispatched('catalog-editor-opened', focusName: false)
            ->assertSet('productId', $this->tomato->id)->assertSet('grades.0.sell', '7350');
    }
}
