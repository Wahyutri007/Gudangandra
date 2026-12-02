<?php

use App\Models\Document;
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
    throw new RuntimeException('Use only the dedicated browser preview database.');
}

if (($argv[1] ?? '') === 'verify') {
    $purchase = Document::where('notes', 'Browser QA operasional')->where('type', 'purchase')->findOrFail($argv[2] ?? 0);
    $sale = Document::where('notes', 'Browser QA operasional')->where('type', 'sale')->where('party_id', $argv[3] ?? 0)->firstOrFail();
    echo json_encode(['farmer_payable' => app(Ledger::class)->outstanding($purchase), 'farmer_debt' => app(Ledger::class)->balance('AR_FARMER', $purchase->party_id), 'customer_due' => app(Ledger::class)->outstanding($sale)]);
    exit;
}

$fixture = DB::transaction(function () {
    $owner = User::where('email', 'browser@gudangandra.test')->where('role', 'owner')->firstOrFail();
    $suffix = bin2hex(random_bytes(4));
    $cash = DB::table('cash_accounts')->where('kind', 'cash')->where('active', true)->orderBy('id')->value('id');
    $farmer = Party::create(['name' => 'Petani operasi '.$suffix, 'type' => 'farmer', 'active' => true]);
    $customer = Party::create(['name' => 'Toke operasi '.$suffix, 'type' => 'customer', 'active' => true]);
    $employee = Party::create(['name' => 'Pekerja operasi '.$suffix, 'type' => 'employee', 'active' => true]);
    $product = Product::create(['name' => 'Sayur operasi '.$suffix, 'active' => true]);
    $grade = $product->grades()->create(['name' => 'Utama', 'active' => true]);
    $warehouse = app(Warehouse::class);
    $tx = fn ($type, $data) => $warehouse->submit($owner, $type, $data + ['operational_date' => today()->toDateString(), 'idempotency_key' => (string) Str::uuid(), 'status' => 'final', 'notes' => 'Browser QA operasional', 'cash_account_id' => $cash]);
    $tx('opening', ['account_code' => 'CASH', 'amount' => '1000000']);
    $purchase = $tx('purchase', ['party_id' => $farmer->id, 'items' => [['product_grade_id' => $grade->id, 'quantity' => '10', 'price' => '5000', 'price_reason' => 'Harga QA']], 'weights' => [['product_id' => $product->id, 'gross' => '10', 'tare' => '0']]]);
    $tx('sale', ['party_id' => $customer->id, 'items' => [['product_grade_id' => $grade->id, 'quantity' => '10', 'price' => '7000', 'price_reason' => 'Harga QA']]]);
    $tx('advance', ['party_id' => $farmer->id, 'amount' => '12000', 'notes' => 'Beli pupuk kebun cabai']);
    $tx('advance', ['party_id' => $farmer->id, 'amount' => '3000', 'notes' => null]);
    $tx('payroll', ['party_id' => $employee->id, 'amount' => '50000', 'notes' => 'Gaji harian uji browser']);

    return ['farmer' => $farmer->name, 'farmerId' => $farmer->id, 'customer' => $customer->name, 'customerId' => $customer->id, 'purchase' => $purchase->id, 'cash' => $cash, 'suffix' => $suffix];
});
echo json_encode($fixture), PHP_EOL;
