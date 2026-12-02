<?php

use App\Models\Document;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Services\FarmDashboard;
use App\Services\Reports;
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
if (($argv[1] ?? '') === 'verify') {
    $farm = (int) $argv[2];
    $farmer = (int) $argv[3];
    $data = app(FarmDashboard::class)->data(app(Reports::class)->filters(['farm_id' => $farm]));
    $picks = DB::table('document_items as i')->join('documents as d', 'd.id', '=', 'i.document_id')
        ->join('crop_cycles as c', 'c.id', '=', 'd.crop_cycle_id')->where('c.farm_id', $farm)->where('d.type', 'harvest')->where('d.status', 'final')->pluck('i.harvest_number');
    $purchase = Document::with('items')->where('type', 'purchase')->where('party_id', $farmer)->where('status', 'final')->latest('id')->first();
    echo json_encode(['totals' => $data['totals'], 'own_picks' => $picks, 'purchase_pick' => $purchase?->items->first()?->harvest_number,
        'plants' => DB::table('farm_products')->where('farm_id', $farm)->count()], JSON_THROW_ON_ERROR).PHP_EOL;
    exit;
}
$owner = User::where('email', 'browser@gudangandra.test')->where('role', 'owner')->firstOrFail();
$suffix = bin2hex(random_bytes(3));
$cash = DB::table('cash_accounts')->where('kind', 'cash')->where('active', true)->value('id');
$tx = fn ($type, $data) => app(Warehouse::class)->submit($owner, $type, $data + [
    'operational_date' => today()->toDateString(), 'status' => 'final', 'cash_account_id' => $cash,
    'idempotency_key' => (string) Str::uuid(), 'notes' => 'QA dashboard ladang '.$suffix,
]);
$product = Product::create(['name' => 'Tomat QA '.$suffix, 'active' => true]);
$second = Product::create(['name' => 'Cabai QA '.$suffix, 'active' => true]);
$grade = $product->grades()->create(['name' => 'A', 'active' => true]);
$farmer = Party::create(['name' => 'Petani QA '.$suffix, 'type' => 'farmer', 'active' => true]);
$otherFarmer = Party::create(['name' => 'Petani lain QA '.$suffix, 'type' => 'farmer', 'active' => true]);
$farms = [];
foreach (['A', 'B'] as $label) {
    $name = 'Ladang '.$label.' dashboard '.$suffix;
    $farm = DB::table('farms')->insertGetId(['name' => $name, 'location' => 'Payakumbuh', 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('farm_products')->insert(['farm_id' => $farm, 'product_id' => $product->id]);
    $farms[] = ['id' => $farm, 'name' => $name];
}
$tx('opening', ['account_code' => 'CASH', 'amount' => '1000000']);
$category = DB::table('categories')->where('type', 'farm_expense')->value('id');
foreach ([$farms[0]['id'] => '400000', $farms[1]['id'] => '200000'] as $farm => $amount) {
    $tx('farm_expense', ['farm_id' => $farm, 'category_id' => $category, 'amount' => $amount]);
    $tx('harvest', ['farm_id' => $farm, 'items' => [['product_grade_id' => $grade->id, 'quantity' => '10', 'price' => '10000', 'harvest_number' => 15]],
        'weights' => [['product_id' => $product->id, 'gross' => '10', 'tare' => '0']]]);
}
$customer = Party::create(['name' => 'Pembeli QA '.$suffix, 'type' => 'customer', 'active' => true]);
$tx('sale', ['party_id' => $customer->id, 'items' => [['product_grade_id' => $grade->id, 'quantity' => '3', 'price' => '20000', 'price_reason' => 'QA harga']]]);
$tx('loss', ['items' => [['product_grade_id' => $grade->id, 'quantity' => '1', 'price' => '0']]]);
echo json_encode(['farms' => $farms, 'product' => $product->only('id', 'name'), 'second' => $second->only('id', 'name'),
    'grade' => $grade->id, 'farmer' => $farmer->only('id', 'name'), 'other_farmer' => $otherFarmer->only('id', 'name')], JSON_THROW_ON_ERROR).PHP_EOL;
