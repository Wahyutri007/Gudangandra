<?php

use App\Models\Product;
use App\Models\User;
use App\Services\FarmDashboard;
use App\Services\FarmPeriods;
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
    $periods = app(FarmPeriods::class)->history((int) $argv[2]);
    $totals = $periods->mapWithKeys(fn ($p) => [$p->number => app(FarmDashboard::class)->data(app(Reports::class)->filters(['farm_period_id' => $p->id]))['totals']]);
    echo json_encode(['periods' => $periods, 'totals' => $totals], JSON_THROW_ON_ERROR).PHP_EOL;
    exit;
}
$owner = User::where('email', 'browser@gudangandra.test')->where('role', 'owner')->firstOrFail();
$suffix = bin2hex(random_bytes(3));
$cash = DB::table('cash_accounts')->where('kind', 'cash')->where('active', true)->value('id');
$tx = fn ($type, $data) => app(Warehouse::class)->submit($owner, $type, $data + [
    'operational_date' => today()->toDateString(), 'status' => 'final', 'cash_account_id' => $cash,
    'idempotency_key' => (string) Str::uuid(), 'notes' => 'QA periode ladang '.$suffix,
]);
$products = [];
foreach (['Tomat', 'Cabai'] as $name) {
    $product = Product::create(['name' => $name.' periode QA '.$suffix, 'active' => true]);
    $grade = $product->grades()->create(['name' => 'A', 'active' => true]);
    $products[] = $product->only('id', 'name') + ['grade' => $grade->id];
}
$tx('opening', ['account_code' => 'CASH', 'amount' => '1000000']);
$farms = [];
foreach (['A', 'B'] as $index => $label) {
    $farm = DB::table('farms')->insertGetId(['name' => 'Ladang '.$label.' periode QA '.$suffix, 'location' => 'Payakumbuh', 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
    $period = app(FarmPeriods::class)->start($owner, $farm, today()->subDays(10)->toDateString(), [$products[$index]['id']]);
    $tx('farm_expense', ['farm_id' => $farm, 'category_id' => DB::table('categories')->where('type', 'farm_expense')->value('id'), 'amount' => '100000']);
    $farms[] = ['id' => $farm, 'period' => $period->id];
}
echo json_encode(['farms' => $farms, 'products' => $products], JSON_THROW_ON_ERROR).PHP_EOL;
