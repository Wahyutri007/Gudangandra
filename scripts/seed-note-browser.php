<?php

use App\Models\Document;
use App\Models\Party;
use App\Models\Product;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (config('database.connections.'.config('database.default').'.database') !== 'gudangandra_preview') {
    throw new RuntimeException('Note import QA requires the isolated preview database.');
}
if (($argv[1] ?? '') === 'verify') {
    $party = Party::where('name', 'like', 'Petani nota QA %')->findOrFail($argv[2] ?? 0);
    echo json_encode(['documents' => Document::whereIn('party_id', [$party->id, (int) ($argv[3] ?? 0)])->count()]), PHP_EOL;
    exit;
}
$data = DB::transaction(function () {
    $suffix = bin2hex(random_bytes(4));
    $farmer = Party::create(['name' => 'Petani nota QA '.$suffix, 'type' => 'farmer', 'active' => true]);
    $customer = Party::create(['name' => 'Toke nota QA '.$suffix, 'type' => 'customer', 'active' => true]);
    $product = Product::create(['name' => 'Tomat nota QA '.$suffix, 'active' => true]);
    $grade = $product->grades()->create(['name' => 'Utama', 'active' => true]);

    return ['farmer' => $farmer->name, 'farmerId' => $farmer->id, 'customer' => $customer->name, 'customerId' => $customer->id, 'product' => $product->name, 'gradeId' => $grade->id];
});
echo json_encode($data), PHP_EOL;
