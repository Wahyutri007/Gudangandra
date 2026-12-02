<?php

use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Services\Reports;
use App\Services\Warehouse;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$target = 'gudangandra_priceflow_preview';
if (($argv[1] ?? '') === 'init') {
    DB::statement('CREATE DATABASE IF NOT EXISTS gudangandra_priceflow_preview CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    config(['database.connections.mysql.database' => $target, 'database.connections.mysql.url' => null, 'database.default' => 'mysql']);
    DB::purge('mysql');
}
if (DB::connection()->getDatabaseName() !== $target) {
    throw new RuntimeException('This fixture only supports gudangandra_priceflow_preview.');
}
if (($argv[1] ?? '') === 'reset-day') {
    DB::table('price_days')->where('operational_date', today()->toDateString())->delete();
    echo json_encode(['reset' => today()->toDateString()]);
    exit;
}
if (($argv[1] ?? '') === 'verify') {
    $f = app(Reports::class)->filters(['period' => 'day', 'day' => today()->toDateString()]);
    echo json_encode([
        'choice' => DB::table('price_days')->where('operational_date', today()->toDateString())->value('choice'),
        'operatingCost' => (string) app(Reports::class)->operations(array_replace($f, ['q' => 'Goni priceflow '.($argv[2] ?? '')]))->sum(DB::raw('l.debit-l.credit')),
        'farmCosts' => app(Reports::class)->farms($f),
        'productsWithThreeGrades' => Product::where('name', 'like', 'Sayur tiga grade QA %')->withCount('grades')->get()->pluck('grades_count', 'name'),
    ], JSON_THROW_ON_ERROR);
    exit;
}
Artisan::call('migrate', ['--force' => true]);
$owner = User::updateOrCreate(['email' => 'priceflow-browser@gudangandra.test'], ['name' => 'QA harga dan laporan', 'role' => 'owner', 'active' => true, 'password' => Hash::make('browser-priceflow-only-2026')]);
$suffix = bin2hex(random_bytes(3));
$product = Product::create(['name' => 'Tomat harga QA '.$suffix, 'active' => true]);
$grades = [];
foreach (['A' => ['5000', '7000'], 'B' => ['4000', '6000'], 'C' => ['3000', '5000']] as $name => [$buy, $sell]) {
    $grade = $product->grades()->create(['name' => $name, 'active' => true]);
    $grades[$name] = $grade->id;
    foreach (['buy' => $buy, 'sell' => $sell] as $side => $price) {
        DB::table('price_histories')->insert(['product_grade_id' => $grade->id, 'side' => $side, 'effective_date' => today()->subDay()->toDateString(), 'party_id' => null, 'price' => $price, 'reason' => 'Fixture preview harga kemarin', 'user_id' => $owner->id]);
    }
}
$farmer = Party::create(['name' => 'Petani priceflow '.$suffix, 'type' => 'farmer', 'active' => true]);
$farm = DB::table('farms')->insertGetId(['name' => 'Kebun priceflow '.$suffix, 'active' => true]);
$expenseCategory = DB::table('categories')->insertGetId(['name' => 'Goni priceflow '.$suffix, 'type' => 'expense', 'active' => true]);
$farmCategory = DB::table('categories')->where('type', 'farm_expense')->where('name', 'Pupuk')->value('id');
$cash = DB::table('cash_accounts')->where('kind', 'cash')->where('active', true)->orderBy('id')->value('id');
app(Warehouse::class)->submit($owner, 'opening', ['operational_date' => today()->toDateString(), 'status' => 'final', 'account_code' => 'CASH', 'cash_account_id' => $cash, 'amount' => '500000', 'idempotency_key' => (string) Str::uuid(), 'notes' => 'Fixture uang preview priceflow']);
DB::table('price_days')->where('operational_date', today()->toDateString())->delete();
echo json_encode(['suffix' => $suffix, 'productId' => $product->id, 'product' => $product->name, 'grades' => $grades, 'farmerId' => $farmer->id, 'farmId' => $farm, 'expenseCategory' => $expenseCategory, 'farmCategory' => $farmCategory, 'today' => today()->toDateString(), 'yesterday' => today()->subDay()->toDateString(), 'month' => today()->format('Y-m')], JSON_THROW_ON_ERROR);
