<?php

use App\Models\Document;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Services\DailyPrices;
use App\Services\Warehouse;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (config('database.connections.'.config('database.default').'.database') !== 'gudangandra_preview') {
    throw new RuntimeException('Daily price QA requires the dedicated preview database.');
}
if (($argv[1] ?? '') === 'verify') {
    $customer = Party::where('name', 'like', 'Toke harga QA %')->findOrFail($argv[2] ?? 0);
    $sale = Document::where('type', 'sale')->where('party_id', $customer->id)->sole();
    echo json_encode(['total' => $sale->total, 'price' => $sale->items->sole()->price, 'customerRules' => DB::table('price_histories')->where('party_id', $customer->id)->count()]), PHP_EOL;
    exit;
}
$fixture = DB::transaction(function () {
    $owner = User::where('email', 'browser@gudangandra.test')->where('role', 'owner')->firstOrFail();
    $suffix = bin2hex(random_bytes(4));
    $tomato = Product::create(['name' => 'Tomat harga QA '.$suffix, 'active' => true]);
    $main = $tomato->grades()->create(['name' => 'Utama', 'active' => true]);
    $second = $tomato->grades()->create(['name' => 'Kedua', 'active' => true]);
    $tomato->grades()->create(['name' => 'Nonaktif', 'active' => false]);
    $cabbage = Product::create(['name' => 'Kol harga QA '.$suffix, 'active' => true]);
    $cabbageGrade = $cabbage->grades()->create(['name' => 'Utama', 'active' => true]);
    $farmer = Party::create(['name' => 'Petani harga QA '.$suffix, 'type' => 'farmer', 'active' => true]);
    $customer = Party::create(['name' => 'Toke harga QA '.$suffix, 'type' => 'customer', 'active' => true]);
    app(DailyPrices::class)->save($owner, today()->toDateString(), [$main->id => ['buy' => '5000', 'sell' => '7000']]);
    DB::table('price_histories')->insert(['product_grade_id' => $main->id, 'effective_date' => today()->toDateString(), 'side' => 'sell', 'party_id' => $customer->id, 'price' => '6800', 'reason' => 'Aturan lama untuk QA', 'user_id' => $owner->id]);
    app(Warehouse::class)->submit($owner, 'purchase', ['operational_date' => today()->toDateString(), 'idempotency_key' => (string) Str::uuid(), 'status' => 'final', 'party_id' => $farmer->id,
        'items' => [['product_grade_id' => $main->id, 'quantity' => '10', 'price' => '5000', 'price_reason' => 'Harga QA']],
        'weights' => [['product_id' => $tomato->id, 'gross' => '10', 'tare' => '0']]]);

    return ['suffix' => $suffix, 'tomato' => $tomato->name, 'cabbage' => $cabbage->name, 'productId' => $tomato->id, 'farmer' => $farmer->name, 'main' => $main->id, 'second' => $second->id, 'cabbageGrade' => $cabbageGrade->id, 'customer' => $customer->name, 'customerId' => $customer->id];
});
echo json_encode($fixture), PHP_EOL;
