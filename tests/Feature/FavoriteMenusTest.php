<?php

namespace Tests\Feature;

use App\Livewire\FavoriteMenus;
use App\Models\User;
use App\Support\MenuCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class FavoriteMenusTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_favorites_follow_the_users_permissions_without_saving_preferences(): void
    {
        $admin = User::factory()->create(['role' => 'owner', 'active' => true]);
        $cashier = User::factory()->create(['role' => 'warehouse', 'active' => true]);

        $this->assertSame(['purchase', 'sale', 'farmers', 'products', 'prices', 'reports', 'farms', 'payroll'], array_column(MenuCatalog::favorites($admin), 'id'));
        $this->assertSame(['purchase', 'sale', 'return', 'harvest'], array_column(MenuCatalog::favorites($cashier), 'id'));
        $this->assertNull($admin->fresh()->favorite_menus);
        $this->assertNull($cashier->fresh()->favorite_menus);
    }

    public function test_the_admin_catalog_includes_business_data_and_reporting_destinations(): void
    {
        $admin = User::factory()->create(['role' => 'owner', 'active' => true]);
        $menus = collect(MenuCatalog::forUser($admin))->keyBy('id');

        foreach (['purchase', 'sale', 'return', 'harvest', 'payroll', 'forecasts', 'crops', 'farm-reports', 'farms', 'reports', 'cash', 'employees', 'users', 'settings'] as $id) {
            $this->assertTrue($menus->has($id), 'Missing business destination: '.$id);
        }
        $this->assertSame('Sayur masuk', $menus['purchase']['label']);
        $this->assertSame('Kirim sayur', $menus['sale']['label']);
        $this->assertSame(route('master.index', 'farms'), $menus['farms']['url']);
        $this->assertSame(route('forecasts'), $menus['forecasts']['url']);
    }

    public function test_admin_and_cashier_roles_receive_the_same_favorites_as_their_existing_aliases(): void
    {
        foreach (['admin' => 'owner', 'cashier' => 'warehouse'] as $role => $alias) {
            $user = User::factory()->create(['role' => $role, 'active' => true]);
            $legacyUser = User::factory()->create(['role' => $alias, 'active' => true]);

            $this->assertSame(MenuCatalog::forUser($legacyUser), MenuCatalog::forUser($user));
            $this->assertSame(MenuCatalog::favorites($legacyUser), MenuCatalog::favorites($user));
        }
    }

    public function test_catalog_destinations_open_for_the_permitted_user(): void
    {
        foreach (['owner', 'warehouse'] as $role) {
            $user = User::factory()->create(['role' => $role, 'active' => true]);
            $this->actingAs($user);

            foreach (MenuCatalog::forUser($user) as $menu) {
                $response = $this->get($menu['url']);
                if ($menu['id'] === 'farm_close') {
                    $response->assertRedirect(route('master.index', 'farms'));
                } else {
                    $response->assertOk();
                }
            }
        }
    }

    public function test_changing_the_default_selection_persists_the_remaining_favorites(): void
    {
        $user = User::factory()->create(['role' => 'warehouse', 'active' => true]);
        $this->actingAs($user);

        Livewire::test(FavoriteMenus::class)->call('toggle', 'purchase')->assertHasNoErrors();

        $this->assertSame(['sale', 'return', 'harvest'], $user->fresh()->favorite_menus);
        Livewire::test(FavoriteMenus::class, ['compact' => true])->assertDontSee('Sayur masuk')
            ->assertSee('Kirim sayur')->assertSee('Sayur kembali')->assertSee('Catat panen');
    }

    public function test_adding_a_favorite_persists_for_the_authenticated_user_only(): void
    {
        $admin = User::factory()->create(['role' => 'owner', 'active' => true]);
        $other = User::factory()->create(['role' => 'owner', 'active' => true]);
        $admin->forceFill(['favorite_menus' => ['purchase']])->save();
        $other->forceFill(['favorite_menus' => ['sale']])->save();
        $this->actingAs($admin);

        Livewire::test(FavoriteMenus::class)->call('toggle', 'forecasts')->assertHasNoErrors();

        $this->assertSame(['purchase', 'forecasts'], $admin->fresh()->favorite_menus);
        $this->assertSame(['sale'], $other->fresh()->favorite_menus);
        Livewire::test(FavoriteMenus::class)->assertViewHas('favoriteMenus', fn ($menus) => array_column($menus, 'id') === ['purchase', 'forecasts']);
    }

    public function test_removing_the_last_favorite_keeps_an_intentionally_empty_selection(): void
    {
        $user = User::factory()->create(['role' => 'warehouse', 'active' => true]);
        $user->forceFill(['favorite_menus' => ['purchase']])->save();
        $this->actingAs($user);

        Livewire::test(FavoriteMenus::class)->call('toggle', 'purchase')->assertHasNoErrors()
            ->assertViewHas('favoriteMenus', []);

        $this->assertSame([], $user->fresh()->favorite_menus);
        $this->assertSame([], MenuCatalog::favorites($user->fresh()));
        Livewire::test(FavoriteMenus::class, ['compact' => true])->assertSee('Belum ada menu favorit.')
            ->assertDontSee('Sayur masuk')->assertSee(route('favorites'), false);
    }

    public function test_arbitrary_and_forbidden_menu_keys_cannot_be_saved(): void
    {
        $user = User::factory()->create(['role' => 'warehouse', 'active' => true]);
        $this->actingAs($user);

        foreach (['reports', 'settings', 'prices', 'farmers', 'expense', 'https://example.com', '../users'] as $id) {
            Livewire::test(FavoriteMenus::class)->call('toggle', $id)->assertHasErrors('menu');
        }

        $this->assertNull($user->fresh()->favorite_menus);
    }

    public function test_saved_keys_are_filtered_against_current_access_without_leaking_shortcuts(): void
    {
        $user = User::factory()->create(['role' => 'warehouse', 'active' => true]);
        $user->forceFill(['favorite_menus' => ['reports', 'purchase', 'farmers', 'unknown-menu', 'purchase']])->save();
        $this->actingAs($user);

        $this->assertSame(['purchase'], array_column(MenuCatalog::favorites($user), 'id'));
        $catalog = array_column(MenuCatalog::forUser($user), 'id');
        foreach (['reports', 'forecasts', 'crops', 'farm-reports', 'cash', 'farmers', 'products', 'users', 'settings', 'collections', 'payroll', 'expense'] as $id) {
            $this->assertNotContains($id, $catalog);
        }
        Livewire::test(FavoriteMenus::class)->assertSee('Sayur masuk')->assertSee('Catat panen')
            ->assertDontSee('Data petani')->assertDontSee('Harga sayur')->assertDontSee('Laporan')
            ->assertDontSee(route('settings'), false)->assertDontSee(route('reports'), false);
    }

    public function test_the_favorites_page_requires_login_and_an_active_account(): void
    {
        $this->get(route('favorites'))->assertRedirect(route('login'));

        $inactive = User::factory()->create(['role' => 'owner', 'active' => false]);
        $this->actingAs($inactive)->get(route('favorites'))->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertSame([], MenuCatalog::forUser($inactive));
        $this->assertSame([], MenuCatalog::favorites($inactive));
    }

    public function test_an_account_deactivated_after_opening_favorites_cannot_change_its_selection(): void
    {
        $user = User::factory()->create(['role' => 'owner', 'active' => true]);
        $this->actingAs($user);
        $component = Livewire::test(FavoriteMenus::class);
        $user->newQuery()->whereKey($user->id)->update(['active' => false]);

        $component->call('toggle', 'reports')->assertForbidden();

        $this->assertNull($user->fresh()->favorite_menus);
    }

    public function test_unknown_roles_have_no_catalog_or_saved_favorites_even_for_public_destinations(): void
    {
        $user = User::factory()->create(['role' => 'unexpected', 'active' => true]);
        $user->forceFill(['favorite_menus' => ['inventory', 'guide', 'purchase', 'reports']])->save();

        $this->assertSame([], MenuCatalog::forUser($user));
        $this->assertSame([], MenuCatalog::favorites($user));
    }

    public function test_unknown_roles_cannot_render_the_livewire_component_directly(): void
    {
        $user = User::factory()->create(['role' => 'unexpected', 'active' => true]);
        $this->actingAs($user);

        Livewire::test(FavoriteMenus::class)->assertForbidden();
    }

    public function test_an_unsupported_role_change_in_the_database_blocks_open_component_rendering_and_toggling(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'active' => true]);
        $user->forceFill(['favorite_menus' => ['inventory', 'guide']])->save();
        $this->actingAs($user);
        $renderingComponent = Livewire::test(FavoriteMenus::class);
        $togglingComponent = Livewire::test(FavoriteMenus::class);
        $user->newQuery()->whereKey($user->id)->update(['role' => 'unexpected']);

        $renderingComponent->call('$refresh')->assertForbidden();
        $togglingComponent->call('toggle', 'guide')->assertForbidden();

        $this->assertSame(['inventory', 'guide'], $user->fresh()->favorite_menus);
    }

    public function test_a_permission_change_is_checked_before_saving_an_open_component(): void
    {
        $user = User::factory()->create(['role' => 'owner', 'active' => true]);
        $this->actingAs($user);
        $component = Livewire::test(FavoriteMenus::class);
        $user->newQuery()->whereKey($user->id)->update(['role' => 'warehouse']);

        $component->call('toggle', 'reports')->assertHasErrors('menu')->assertDontSee('Laporan');

        $this->assertNull($user->fresh()->favorite_menus);
    }

    public function test_compact_favorites_show_selected_links_and_the_management_link(): void
    {
        $user = User::factory()->create(['role' => 'owner', 'active' => true]);
        $user->forceFill(['favorite_menus' => ['purchase', 'farmers']])->save();
        $this->actingAs($user);

        Livewire::test(FavoriteMenus::class, ['compact' => true])->assertSee('Sayur masuk')->assertSee('Data petani')
            ->assertSee('Ubah')->assertSee(route('favorites'), false)->assertDontSee('Semua menu')
            ->assertDontSee('Kirim sayur');
        $this->get(route('favorites'))->assertOk()->assertSeeLivewire(FavoriteMenus::class)
            ->assertSee('Atur favorit')->assertSee('Tambah Kirim sayur ke favorit');
    }
}
