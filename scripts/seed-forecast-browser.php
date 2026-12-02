<?php

use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Services\Forecasts;
use App\Services\Warehouse;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (config('database.connections.'.config('database.default').'.database') !== 'gudangandra_preview') {
    throw new RuntimeException('Use only the dedicated browser preview database.');
}
Artisan::call('migrate', ['--force' => true]);
$owner = User::where('email', 'browser@gudangandra.test')->where('role', 'owner')->firstOrFail();
$suffix = bin2hex(random_bytes(4));
$fixture = DB::transaction(function () use ($owner, $suffix) {
    $farmer = Party::create(['type' => 'farmer', 'name' => 'Petani panen QA '.$suffix, 'active' => true]);
    $product = Product::create(['name' => 'Tomat panen QA '.$suffix, 'active' => true]);
    $grade = $product->grades()->create(['name' => 'Utama', 'active' => true]);
    $doc = app(Warehouse::class)->submit($owner, 'purchase', [
        'party_id' => $farmer->id, 'operational_date' => today()->toDateString(),
        'idempotency_key' => (string) Str::uuid(), 'status' => 'final',
        'items' => [['product_grade_id' => $grade->id, 'quantity' => '100', 'price' => '5000',
            'price_reason' => 'Fixture browser QA', 'harvest_number' => 1]],
        'weights' => [['product_id' => $product->id, 'gross' => '100', 'tare' => '0']],
    ]);

    $crop = $doc->items->first()->farmerCrop;

    return ['farmer' => $farmer->name, 'farmerId' => $farmer->id, 'product' => $product->name,
        'productId' => $product->id, 'gradeId' => $grade->id, 'cropId' => $crop->id, 'purchaseId' => $doc->id, 'date' => today()->toDateString()];
});
app(Forecasts::class)->refresh(true);
echo json_encode($fixture, JSON_THROW_ON_ERROR);
