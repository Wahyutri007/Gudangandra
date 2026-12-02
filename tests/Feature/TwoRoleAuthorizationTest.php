<?php

use App\Models\InventoryLot;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Services\DailyPrices;
use App\Services\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 11, 28)->startOfDay());
});

test('administrators and legacy administrators can manage the application directly', function (string $role) {
    $user = User::factory()->create(['role' => $role, 'active' => true]);
    $this->actingAs($user);

    foreach (['/master/users', '/master/farmers', '/laporan', '/pengaturan', '/transaksi/opening/baru'] as $url) {
        $this->get($url)->assertOk();
    }

    $this->post('/master/farmers', ['name' => 'Petani dari '.$role])->assertRedirect();
    $this->assertDatabaseHas('parties', ['name' => 'Petani dari '.$role, 'type' => 'farmer']);
    expect($user->isAdmin())->toBeTrue()->and($user->isCashier())->toBeFalse()->and($user->roleLabel())->toBe('Admin');
})->with(['admin', 'owner', 'finance']);

test('cashiers and legacy warehouse users can access vegetable recording but cannot manage finance', function (string $role) {
    $user = User::factory()->create(['role' => $role, 'active' => true]);
    $this->actingAs($user);

    foreach (['purchase', 'sale', 'return', 'harvest'] as $type) {
        $this->get('/transaksi/'.$type)->assertOk();
        $this->get('/transaksi/'.$type.'/baru')->assertOk();
    }
    foreach (['/master/users', '/master/farmers', '/master/products', '/master/prices', '/laporan', '/laporan/ekspor/csv', '/pengaturan', '/transaksi/opening/baru', '/transaksi/expense', '/jemput-uang'] as $url) {
        $this->get($url)->assertForbidden();
    }
    $this->post('/master/farmers', ['name' => 'Tidak boleh dibuat'])->assertForbidden();
    $this->assertDatabaseMissing('parties', ['name' => 'Tidak boleh dibuat']);
    expect($user->isCashier())->toBeTrue()->and($user->isAdmin())->toBeFalse()->and($user->roleLabel())->toBe('Kasir');
})->with(['cashier', 'warehouse']);

test('cashiers can save vegetable records and only edit their own records', function () {
    $cashier = User::factory()->create(['role' => 'cashier', 'active' => true]);
    $other = User::factory()->create(['role' => 'cashier', 'active' => true]);
    $admin = User::factory()->create(['role' => 'admin', 'active' => true]);
    $product = Product::create(['name' => 'Tomat otorisasi', 'active' => true]);
    $grade = $product->grades()->create(['name' => 'Utama', 'active' => true]);
    $this->actingAs($cashier);

    foreach (['purchase', 'sale', 'return', 'harvest'] as $type) {
        $party = Party::create(['name' => 'Nama '.$type, 'type' => $type === 'sale' ? 'customer' : 'farmer', 'active' => true]);
        $document = app(Warehouse::class)->submit($cashier, $type, [
            'operational_date' => today()->toDateString(), 'idempotency_key' => (string) Str::uuid(),
            'status' => 'draft', 'party_id' => $party->id, 'items' => [['product_grade_id' => $grade->id]],
        ]);
        $this->assertDatabaseHas('documents', ['id' => $document->id, 'type' => $type, 'user_id' => $cashier->id, 'status' => 'draft']);
        $this->get(route('documents.show', $document))->assertOk();
        $this->get(route('documents.edit', $document))->assertOk();
        $this->actingAs($other)->get(route('documents.show', $document))->assertOk();
        $this->get(route('documents.edit', $document))->assertForbidden();
        $this->post(route('documents.cancel', $document), ['reason' => 'Bukan nota sendiri'])->assertForbidden();
        $this->actingAs($admin)->get(route('documents.edit', $document))->assertOk();
        $this->actingAs($cashier);
    }
});

test('cashiers can finalize purchases sales and returns at the prices set by an administrator', function (string $role) {
    $admin = User::factory()->create(['role' => 'admin', 'active' => true]);
    $cashier = User::factory()->create(['role' => $role, 'active' => true]);
    $farmer = Party::create(['name' => 'Petani harga admin', 'type' => 'farmer', 'active' => true]);
    $customer = Party::create(['name' => 'Toke harga admin', 'type' => 'customer', 'active' => true]);
    $product = Product::create(['name' => 'Tomat kasir', 'active' => true]);
    $grade = $product->grades()->create(['name' => 'Utama', 'active' => true]);
    app(DailyPrices::class)->save($admin, today()->toDateString(), [$grade->id => ['buy' => '5000', 'sell' => '7000']]);
    $warehouse = app(Warehouse::class);
    $base = ['operational_date' => today()->toDateString(), 'status' => 'final'];
    $purchase = $warehouse->submit($cashier, 'purchase', $base + [
        'idempotency_key' => (string) Str::uuid(), 'party_id' => $farmer->id, 'harvest_tracking' => 'date',
        'weights' => [['product_id' => $product->id, 'gross' => '2', 'tare' => '0']],
        'items' => [['product_grade_id' => $grade->id, 'quantity' => '2', 'price' => '5000']],
    ]);
    $sale = $warehouse->submit($cashier, 'sale', $base + [
        'idempotency_key' => (string) Str::uuid(), 'party_id' => $customer->id,
        'items' => [['product_grade_id' => $grade->id, 'quantity' => '1', 'price' => '7000']],
    ]);
    $return = $warehouse->submit($cashier, 'return', $base + [
        'idempotency_key' => (string) Str::uuid(), 'reference_id' => $sale->id, 'notes' => 'Sebagian sayur dikembalikan',
        'items' => [['original_item_id' => $sale->items->first()->id, 'quantity' => '0.5']],
    ]);

    expect($purchase->total)->toBe('10000.00')->and($sale->total)->toBe('7000.00')
        ->and($return->status)->toBe('final')->and(InventoryLot::first()->remaining_quantity)->toBe('1.500');
    $this->assertDatabaseHas('documents', ['id' => $return->id, 'user_id' => $cashier->id]);
})->with(['cashier', 'warehouse']);

test('financial documents are restricted to administrators and unknown roles fail closed', function () {
    $admin = User::factory()->create(['role' => 'admin', 'active' => true]);
    $document = app(Warehouse::class)->submit($admin, 'expense', [
        'operational_date' => today()->toDateString(), 'idempotency_key' => (string) Str::uuid(), 'status' => 'draft',
    ]);
    foreach (['cashier', 'warehouse'] as $role) {
        $user = User::factory()->create(['role' => $role, 'active' => true]);
        $this->actingAs($user)->get(route('documents.show', $document))->assertForbidden();
        $this->get(route('documents.print', $document))->assertForbidden();
        $this->get(route('documents.edit', $document))->assertForbidden();
    }
    $unknown = User::factory()->create(['role' => 'unexpected', 'active' => true]);
    expect(Gate::forUser($unknown)->allows('view', $document))->toBeFalse()
        ->and(Gate::forUser($unknown)->allows('update', $document))->toBeFalse();
    foreach (['admin', 'owner', 'finance'] as $role) {
        $user = User::factory()->create(['role' => $role, 'active' => true]);
        $this->actingAs($user)->get(route('documents.show', $document))->assertOk();
        $this->get(route('documents.edit', $document))->assertOk();
    }
});

test('inactive and unrecognized accounts cannot log in or use an existing session', function (string $role, bool $active) {
    $user = User::factory()->create(['role' => $role, 'active' => $active]);
    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
    $this->assertGuest();
    $this->actingAs($user)->get('/')->assertRedirect('/login');
    $this->assertGuest();
    foreach (['manage', 'set-prices', 'reports'] as $ability) {
        expect(Gate::forUser($user)->allows($ability))->toBeFalse();
    }
    expect(Gate::forUser($user)->allows('transact', 'purchase'))->toBeFalse();
})->with([['admin', false], ['cashier', false], ['unexpected', true], ['', true]]);

test('unknown transaction types are denied even for administrators', function () {
    $admin = User::factory()->create(['role' => 'admin', 'active' => true]);
    $this->actingAs($admin)->get('/transaksi/unknown/baru')->assertForbidden();
});

test('user management offers only the two current roles while displaying legacy accounts safely', function () {
    $admin = User::factory()->create(['role' => 'admin', 'active' => true]);
    $legacy = User::factory()->create(['role' => 'finance', 'active' => true]);
    $this->actingAs($admin)->get(route('master.edit', ['users', $legacy->id]))->assertOk()
        ->assertViewHas('options', fn ($options) => $options['role'] === ['admin' => 'Admin', 'cashier' => 'Kasir'])
        ->assertViewHas('editing', fn ($editing) => $editing->role === 'admin')
        ->assertViewHas('rows', fn ($rows) => $rows->firstWhere('id', $legacy->id)->role === 'admin');
    $this->assertDatabaseHas('users', ['id' => $legacy->id, 'role' => 'finance']);
});

test('new accounts accept current roles and reject legacy or unknown role values', function (string $role, bool $allowed) {
    $admin = User::factory()->create(['role' => 'admin', 'active' => true]);
    $data = ['name' => 'Akun baru', 'email' => 'baru@example.test', 'role' => $role, 'password' => 'kata-sandi-baru-2026'];
    $response = $this->actingAs($admin)->post('/master/users', $data);
    if ($allowed) {
        $response->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['email' => $data['email'], 'role' => $role, 'active' => true]);
    } else {
        $response->assertSessionHasErrors('role');
        $this->assertDatabaseMissing('users', ['email' => $data['email']]);
    }
})->with([['admin', true], ['cashier', true], ['owner', false], ['finance', false], ['warehouse', false], ['unexpected', false]]);

test('administrators cannot demote or deactivate their own account', function (string $role) {
    $admin = User::factory()->create(['role' => $role, 'active' => true]);
    $this->actingAs($admin)->post(route('master.save', ['users', $admin->id]), [
        'name' => $admin->name, 'email' => $admin->email, 'role' => 'cashier',
    ])->assertSessionHasErrors();
    $this->post(route('master.toggle', ['users', $admin->id]))->assertSessionHasErrors();
    $this->assertDatabaseHas('users', ['id' => $admin->id, 'role' => $role, 'active' => true]);
})->with(['admin', 'owner', 'finance']);

test('last active administrator protection counts current and legacy administrator roles', function (string $role) {
    $lastAdmin = User::factory()->create(['role' => $role, 'active' => true]);
    User::factory()->create(['role' => 'admin', 'active' => false]);
    $staleActor = User::factory()->create(['role' => 'cashier', 'active' => true]);
    $staleActor->role = 'admin';
    $this->actingAs($staleActor)->post(route('master.save', ['users', $lastAdmin->id]), [
        'name' => $lastAdmin->name, 'email' => $lastAdmin->email, 'role' => 'cashier',
    ])->assertSessionHasErrors();
    $this->post(route('master.toggle', ['users', $lastAdmin->id]))->assertSessionHasErrors();
    $this->assertDatabaseHas('users', ['id' => $lastAdmin->id, 'role' => $role, 'active' => true]);
})->with(['admin', 'owner', 'finance']);

test('an administrator can demote another legacy administrator and deactivate another administrator', function () {
    $admin = User::factory()->create(['role' => 'admin', 'active' => true]);
    $legacy = User::factory()->create(['role' => 'finance', 'active' => true]);
    $owner = User::factory()->create(['role' => 'owner', 'active' => true]);
    $this->actingAs($admin)->post(route('master.save', ['users', $legacy->id]), [
        'name' => $legacy->name, 'email' => $legacy->email, 'role' => 'cashier',
    ])->assertRedirect()->assertSessionHasNoErrors();
    $this->post(route('master.toggle', ['users', $owner->id]))->assertRedirect()->assertSessionHasNoErrors();
    $this->assertDatabaseHas('users', ['id' => $legacy->id, 'role' => 'cashier']);
    $this->assertDatabaseHas('users', ['id' => $owner->id, 'active' => false]);
    expect(User::admins()->where('active', true)->pluck('id')->all())->toBe([$admin->id]);
});

test('first account setup creates an administrator and existing administrator aliases prevent another setup', function () {
    $this->app->instance('env', 'local');
    $this->get('/setup')->assertOk();
    $this->post('/setup', ['_token' => csrf_token(), 'name' => 'Admin awal', 'email' => 'awal@example.test', 'password' => 'kata-sandi-awal-2026', 'password_confirmation' => 'kata-sandi-awal-2026'])->assertRedirect(route('getting-started'));
    expect(auth()->user()->role)->toBe('admin');
});

test('setup is unavailable when any current or legacy administrator already exists', function (string $role) {
    $this->app->instance('env', 'local');
    User::factory()->create(['role' => $role, 'active' => false]);
    $this->get('/setup')->assertNotFound();
    $this->post('/setup', ['_token' => csrf_token()])->assertNotFound();
})->with(['admin', 'owner', 'finance']);

test('favorite menu preferences are cast without being mass assignable', function () {
    $user = new User;
    $user->setRawAttributes(['favorite_menus' => '["purchase","sale"]']);
    expect($user->favorite_menus)->toBe(['purchase', 'sale'])
        ->and($user->isFillable('favorite_menus'))->toBeFalse();
});
