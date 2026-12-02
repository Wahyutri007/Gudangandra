<?php

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\Party;
use App\Models\Product;
use App\Models\ProductGrade;
use App\Models\User;
use App\Services\Warehouse;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

if (config('database.connections.'.config('database.default').'.database') !== 'gudangandra_preview') {
    throw new RuntimeException('Browser fixtures require dedicated preview database.');
}
if (User::where('email', 'browser@gudangandra.test')->exists()) {
    echo "Browser fixtures already exist.\n";
    exit;
}
$u = User::create(['name' => 'Andra (uji browser)', 'email' => 'browser@gudangandra.test', 'password' => 'browser-test-only-2026', 'role' => 'owner', 'active' => true]);
$farmer = Party::create(['name' => 'Pak Ahmad', 'type' => 'farmer']);
$customer = Party::create(['name' => 'Toke Budi', 'type' => 'customer']);
Party::create(['name' => 'Tani Makmur', 'type' => 'vendor']);
Party::create(['name' => 'Ibu Sari', 'type' => 'employee']);
$grades = [];
foreach (['Timun', 'Tomat', 'Terong'] as $name) {
    $p = Product::firstOrCreate(['name' => $name]);
    $grades[] = ProductGrade::create(['product_id' => $p->id, 'name' => $name === 'Timun' ? 'Nomor 1' : ($name === 'Tomat' ? 'A' : 'Lalap')]);
}
$cash = DB::table('cash_accounts')->value('id');
$wh = app(Warehouse::class);
$tx = fn ($type, $date, $data) => $wh->submit($u, $type, array_replace(['operational_date' => $date, 'idempotency_key' => (string) Str::uuid(), 'status' => 'final', 'cash_account_id' => $cash, 'notes' => 'Data khusus pengujian browser'], $data));
$tx('opening', today()->subDays(6)->toDateString(), ['account_code' => 'CASH', 'amount' => '15000000']);
foreach (range(6, 0) as $i) {
    $date = today()->subDays($i)->toDateString();
    $g = $grades[$i % 3];
    $qty = (string) (100 + $i * 10);
    $item = ['product_grade_id' => $g->id, 'quantity' => $qty, 'price' => '5000', 'price_reason' => 'Kualitas disepakati'];
    $tx('purchase', $date, ['party_id' => $farmer->id, 'weights' => [['product_id' => $g->product_id, 'gross' => $qty, 'tare' => '0']], 'items' => [$item], 'paid' => (string) ((100 + $i * 10) * 3000)]);
    $item['quantity'] = (string) (70 + $i * 8);
    $item['price'] = (string) (6800 + $i * 100);
    $tx('sale', $date, ['party_id' => $customer->id, 'items' => [$item], 'paid' => '300000', 'due_date' => today()->addDay()->toDateString()]);
}
echo "Browser fixtures created in isolated database.\n";
