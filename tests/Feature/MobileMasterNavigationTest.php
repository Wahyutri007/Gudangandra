<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MobileMasterNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_find_masters_and_prices_from_menu_without_a_daily_price_decision(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'owner', 'active' => true]))
            ->get(route('menu'))
            ->assertOk()
            ->assertSee('Data usaha')
            ->assertSee('Data petani')
            ->assertSee('Data sayur')
            ->assertSee('Harga sayur')
            ->assertSee(route('master.index', 'farmers'), false)
            ->assertSee(route('master.index', 'products'), false)
            ->assertSee(route('master.index', 'prices'), false)
            ->assertSee('daily-price-settings', false)
            ->assertDontSee('price-day-start', false);
    }

    public function test_farmer_master_has_direct_access_to_its_named_form(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'owner', 'active' => true]))
            ->get(route('master.index', 'farmers'))
            ->assertOk()
            ->assertSee('Data petani')
            ->assertSee('Tambah petani')
            ->assertSee('href="#master-editor"', false)
            ->assertSee('Nama petani')
            ->assertSee('Nomor telepon')
            ->assertSee('type="tel"', false);
    }

    public function test_legacy_finance_sees_admin_master_access_while_warehouse_keeps_existing_access_limits(): void
    {
        $finance = User::factory()->create(['role' => 'finance', 'active' => true]);
        $this->actingAs($finance)->get(route('menu'))
            ->assertOk()->assertSee('Harga sayur')->assertSee('Data petani');

        $warehouse = User::factory()->create(['role' => 'warehouse', 'active' => true]);
        $this->actingAs($warehouse)->get(route('menu'))
            ->assertOk()->assertDontSee('Data petani')->assertDontSee('Harga sayur')
            ->assertDontSee('daily-price-settings', false);
    }
}
