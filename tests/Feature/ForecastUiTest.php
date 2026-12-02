<?php

namespace Tests\Feature;

use App\Livewire\QuickEntry;
use App\Models\FarmerCrop;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Services\FarmerCrops;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ForecastUiTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Party $farmer;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-28 10:00', 'Asia/Jakarta'));
        $this->owner = User::factory()->create(['role' => 'owner', 'active' => true]);
        $this->actingAs($this->owner);
        $this->farmer = Party::create(['name' => 'Petani UI panen', 'type' => 'farmer', 'active' => true]);
        $this->product = Product::create(['name' => 'Tomat UI']);
        $this->product->grades()->create(['name' => 'A', 'active' => true]);
    }

    private function crop(): FarmerCrop
    {
        return app(FarmerCrops::class)->save($this->owner, [
            'party_id' => $this->farmer->id, 'product_id' => $this->product->id,
            'name' => 'Musim UI', 'location' => 'Kebun timur', 'planted_on' => '2026-09-01',
            'first_harvest_on' => '2026-11-28', 'last_harvest_on' => '2026-12-28',
            'harvest_interval_days' => 7, 'expected_harvests' => 4,
            'status' => 'growing', 'condition' => 'healthy',
        ]);
    }

    public function test_forecast_and_crop_pages_explain_empty_data_and_are_linked(): void
    {
        $this->get('/prediksi')->assertOk()->assertSee('Prediksi gudang')->assertSee('Belum ada hasil prediksi');
        $this->get('/tanam-petani')->assertOk()->assertSee('Riwayat pasokan & panen');
        $this->get('/tanam-petani/baru')->assertRedirect(route('transactions.create', 'purchase'));
        $this->get('/prediksi/acuan')->assertRedirect(route('forecasts'))->assertDontSee('Tanggal tanam');
        $this->get('/')->assertOk()->assertSee('Perkiraan harga')->assertSee('Riwayat panen');
    }

    public function test_legacy_pick_is_cleared_when_farmer_changes(): void
    {
        $crop = $this->crop();
        $other = Party::create(['name' => 'Petani UI lain', 'type' => 'farmer', 'active' => true]);
        $form = Livewire::test(QuickEntry::class, ['type' => 'purchase'])
            ->call('chooseParty', $this->farmer->id)->call('selectProduct', $this->product->id)
            ->assertDontSee('Musim tanam')->assertDontSee('Panen ke')
            ->set('form.items.0.quantity', '10')
            ->set('form.items.0.farmer_crop_id', (string) $crop->id)
            ->assertSet('form.items.0.harvest_number', null)
            ->call('chooseParty', $other->id)
            ->assertSet('form.items.0.farmer_crop_id', '')
            ->assertSet('form.items.0.harvest_number', null);
    }

    public function test_legacy_finance_has_admin_forecast_and_crop_access_while_cashiers_are_denied(): void
    {
        $finance = User::factory()->create(['role' => 'finance', 'active' => true]);
        $this->actingAs($finance)->get('/prediksi')->assertOk();
        $this->get('/tanam-petani')->assertOk();
        $this->get('/tanam-petani/baru')->assertRedirect(route('transactions.create', 'purchase'));
        $this->post('/prediksi/faktor', [])->assertStatus(410);
        $warehouse = User::factory()->create(['role' => 'warehouse', 'active' => true]);
        $this->actingAs($warehouse)->get('/prediksi')->assertForbidden();
    }

    public function test_retired_inputs_cannot_create_or_change_manual_forecast_data(): void
    {
        foreach (['/prediksi/harga-pasar', '/prediksi/faktor', '/prediksi/padanan', '/prediksi/lokasi-cuaca', '/prediksi/faktor/1/hapus'] as $path) {
            $this->post($path, [])->assertStatus(410);
        }
        $this->assertDatabaseCount('market_prices', 0);
        $this->assertDatabaseCount('forecast_factors', 0);
        $this->assertDatabaseMissing('settings', ['key' => 'forecast_weather_locations']);
    }
}
