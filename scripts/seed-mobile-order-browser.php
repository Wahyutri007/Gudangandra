<?php

use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Services\Warehouse;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (DB::connection()->getDatabaseName() !== 'gudangandra_preview') {
    throw new RuntimeException('Only the isolated preview database is allowed.');
}
$owner = User::where('email', 'browser@gudangandra.test')->where('role', 'owner')->firstOrFail();
$suffix = bin2hex(random_bytes(3));
$customer = Party::create(['name' => 'Toko Sayur Pasar Ibuah QA '.$suffix, 'type' => 'customer', 'active' => true]);
$farmer = Party::create(['name' => 'Petani Payakumbuh QA '.$suffix, 'type' => 'farmer', 'active' => true]);
$items = $weights = [];
foreach (['Tomat', 'Timun'] as $name) {
    $product = Product::with('grades')->where('active', true)->where('name', $name)->firstOrFail();
    $items[] = ['product_grade_id' => $product->grades->firstWhere('active', true)->id, 'quantity' => '50', 'price' => '5000', 'price_reason' => 'QA tampilan mobile', 'harvest_number' => 1];
    $weights[] = ['product_id' => $product->id, 'gross' => '50', 'tare' => '0'];
}
app(Warehouse::class)->submit($owner, 'purchase', ['operational_date' => today()->toDateString(), 'status' => 'final',
    'party_id' => $farmer->id, 'cash_account_id' => DB::table('cash_accounts')->where('active', true)->value('id'),
    'idempotency_key' => (string) Str::uuid(), 'notes' => 'QA tampilan mobile, database preview',
    'items' => $items, 'weights' => $weights]);
echo json_encode(['customer' => $customer->only('id', 'name'), 'farmer' => $farmer->only('id', 'name')], JSON_THROW_ON_ERROR).PHP_EOL;
