<?php

use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Services\Ledger;
use App\Services\Warehouse;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (config('database.connections.'.config('database.default').'.database') !== 'gudangandra_preview') {
    throw new RuntimeException('WhatsApp browser fixtures require the dedicated preview database.');
}

if (($argv[1] ?? '') === 'verify') {
    $farmer = Party::where('name', 'like', 'Petani pesan QA %')->where('type', 'farmer')->findOrFail($argv[2] ?? 0);
    $customer = Party::where('name', 'like', 'Toke pesan QA %')->where('type', 'customer')->findOrFail($argv[3] ?? 0);
    echo json_encode(['farmer_phone' => $farmer->phone, 'farmer_debt' => app(Ledger::class)->balance('AR_FARMER', $farmer->id), 'farmer_payable' => app(Ledger::class)->balance('AP_FARMER', $farmer->id), 'customer_due' => app(Ledger::class)->balance('AR_CUSTOMER', $customer->id)]), PHP_EOL;
    exit;
}

$fixture = DB::transaction(function () {
    $owner = User::where('email', 'browser@gudangandra.test')->where('role', 'owner')->firstOrFail();
    $suffix = bin2hex(random_bytes(4));
    $cash = DB::table('cash_accounts')->insertGetId(['name' => 'Kas pesan QA '.$suffix, 'kind' => 'cash', 'active' => true]);
    $farmer = Party::create(['name' => 'Petani pesan QA '.$suffix, 'type' => 'farmer', 'phone' => '081234567890', 'active' => true]);
    $customer = Party::create(['name' => 'Toke pesan QA '.$suffix, 'type' => 'customer', 'phone' => '+62 812-3456-7890', 'active' => true]);
    $product = Product::create(['name' => 'Tomat pesan QA '.$suffix, 'active' => true]);
    $grade = $product->grades()->create(['name' => 'Utama', 'active' => true]);
    $tx = fn ($type, $data) => app(Warehouse::class)->submit($owner, $type, $data + ['operational_date' => today()->toDateString(), 'idempotency_key' => (string) Str::uuid(), 'status' => 'final', 'cash_account_id' => $cash]);
    $tx('opening', ['account_code' => 'CASH', 'amount' => '10000']);
    $tx('advance', ['party_id' => $farmer->id, 'amount' => '100', 'notes' => 'Beli pupuk cabai']);
    $tx('purchase', ['party_id' => $farmer->id, 'paid' => '200', 'items' => [['product_grade_id' => $grade->id, 'quantity' => '100', 'price' => '10', 'price_reason' => 'Harga QA']], 'weights' => [['product_id' => $product->id, 'gross' => '100', 'tare' => '0']]]);
    $tx('sale', ['party_id' => $customer->id, 'paid' => '200', 'items' => [['product_grade_id' => $grade->id, 'quantity' => '100', 'price' => '20', 'price_reason' => 'Harga QA']]]);
    $tx('customer_receipt', ['party_id' => $customer->id, 'amount' => '500', 'deduction' => '100', 'notes' => 'Potongan disepakati']);

    return ['farmer' => $farmer->name, 'farmerId' => $farmer->id, 'customer' => $customer->name, 'customerId' => $customer->id, 'date' => today()->toDateString()];
});
echo json_encode($fixture), PHP_EOL;
