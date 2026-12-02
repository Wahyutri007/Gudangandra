<?php

use App\Models\Document;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Services\Ledger;
use App\Services\Reports;
use App\Services\Warehouse;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (config('database.connections.'.config('database.default').'.database') !== 'gudangandra_preview') {
    throw new RuntimeException('Stock browser fixtures require the dedicated preview database.');
}

if (($argv[1] ?? '') === 'verify') {
    if (! ctype_digit($argv[2] ?? '')) {
        throw new RuntimeException('Fixture purchase ID required.');
    }
    $purchase = Document::where('type', 'purchase')->where('notes', 'Browser QA sisa gudang')->findOrFail($argv[2]);
    $day = app(Reports::class)->stockDay(today()->toDateString(), $purchase->items->sole()->product_grade_id);
    echo json_encode($day['totals'] + ['farmer_due' => app(Ledger::class)->outstanding($purchase)]), PHP_EOL;
    exit;
}

$fixture = DB::transaction(function () {
    $owner = User::where('email', 'browser@gudangandra.test')->where('role', 'owner')->firstOrFail();
    $suffix = bin2hex(random_bytes(4));
    $name = 'Tomat sisa UI '.$suffix;
    $product = Product::create(['name' => $name, 'active' => true]);
    $grade = $product->grades()->create(['name' => 'Utama', 'active' => true]);
    $farmer = Party::create(['name' => 'Supplier sisa '.$suffix, 'type' => 'farmer', 'active' => true]);
    $customer = Party::create(['name' => 'Pembeli sisa '.$suffix, 'type' => 'customer', 'active' => true]);
    $date = today()->toDateString();
    $base = ['operational_date' => $date, 'status' => 'final', 'notes' => 'Browser QA sisa gudang'];
    $item = ['product_grade_id' => $grade->id, 'quantity' => '100', 'price' => '5000', 'price_reason' => 'Harga fixture browser'];
    $purchase = app(Warehouse::class)->submit($owner, 'purchase', $base + [
        'idempotency_key' => (string) Str::uuid(), 'party_id' => $farmer->id, 'items' => [$item],
        'weights' => [['product_id' => $product->id, 'gross' => '100', 'tare' => '0']],
    ]);
    $item['quantity'] = '70';
    $item['price'] = '7000';
    app(Warehouse::class)->submit($owner, 'sale', $base + ['idempotency_key' => (string) Str::uuid(), 'party_id' => $customer->id, 'items' => [$item]]);
    DB::table('price_histories')->insert([
        'product_grade_id' => $grade->id, 'effective_date' => $date, 'side' => 'sell', 'party_id' => null,
        'price' => '7000', 'reason' => 'Harga fixture browser', 'user_id' => $owner->id, 'created_at' => now(), 'updated_at' => now(),
    ]);

    return ['name' => $name, 'grade' => $grade->id, 'customer' => $customer->name, 'date' => $date, 'purchase' => $purchase->id];
});
echo json_encode($fixture), PHP_EOL;
