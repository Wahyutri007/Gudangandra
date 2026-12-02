<?php

use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (DB::connection()->getDatabaseName() !== 'gudangandra_preview') {
    throw new RuntimeException('POS browser fixtures require the dedicated preview database.');
}

foreach (['admin', 'cashier'] as $role) {
    $user = User::updateOrCreate(['email' => $role.'-pos@gudangandra.test'], [
        'name' => $role === 'admin' ? 'Admin uji favorit' : 'Kasir uji favorit',
        'password' => 'browser-test-only-2026', 'role' => $role, 'active' => true,
    ]);
    $user->forceFill(['favorite_menus' => null])->save();
}
echo "POS accounts prepared only in gudangandra_preview.\n";
