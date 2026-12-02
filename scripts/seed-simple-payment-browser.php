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
    throw new RuntimeException('Payment QA requires the dedicated preview database.');
}
if (($argv[1] ?? '') === 'verify') {
    $cash = DB::table('cash_accounts')->where('kind', 'cash')->where('active', true)->find($argv[2] ?? 0);
    if (! $cash) {
        throw new RuntimeException('Choose a payment QA fixture account.');
    }
    $farmer = Party::where('type', 'farmer')->where('name', 'like', 'Petani bayar QA %')->findOrFail($argv[3] ?? 0);
    $customer = Party::where('type', 'customer')->where('name', 'like', 'Toke bayar QA %')->findOrFail($argv[4] ?? 0);
    $docs = Document::whereIn('party_id', [$farmer->id, $customer->id])->whereIn('type', ['purchase', 'sale'])->where('payload->entry_mode', 'simple')->orderBy('id')->get();
    $movement = DB::table('journal_lines as l')->join('journal_entries as j', 'j.id', '=', 'l.journal_entry_id')
        ->whereIn('j.document_id', $docs->pluck('id'))->where('l.account_code', 'CASH')->where('l.cash_account_id', $cash->id)->sum(DB::raw('l.debit - l.credit'));
    echo json_encode(['payments' => $docs->map(fn ($doc) => ['type' => $doc->type, 'choice' => $doc->payload['payment_choice'], 'paid' => $doc->paid, 'plan' => $doc->collection_plan, 'due' => $doc->due_date, 'cashAccount' => (int) $doc->cash_account_id])->all(), 'cashMovement' => bcadd((string) $movement, '0', 2)]), PHP_EOL;
    exit;
}
$fixture = DB::transaction(function () {
    $owner = User::where('email', 'browser@gudangandra.test')->where('role', 'owner')->firstOrFail();
    $suffix = bin2hex(random_bytes(4));
    $cash = DB::table('cash_accounts')->where('kind', 'cash')->where('active', true)->orderBy('id')->value('id');
    if (! $cash) {
        throw new RuntimeException('Activate a cash account in the preview database before testing payments.');
    }
    $farmer = Party::create(['name' => 'Petani bayar QA '.$suffix, 'type' => 'farmer', 'active' => true]);
    $customer = Party::create(['name' => 'Toke bayar QA '.$suffix, 'type' => 'customer', 'active' => true, 'collection_plan' => 'three_deliveries']);
    $product = Product::create(['name' => 'Sayur bayar QA '.$suffix, 'active' => true]);
    $grade = $product->grades()->create(['name' => 'Utama', 'active' => true]);
    app(DailyPrices::class)->save($owner, today()->toDateString(), [$grade->id => ['buy' => '5000', 'sell' => '7000']]);
    $base = ['operational_date' => today()->toDateString(), 'cash_account_id' => $cash, 'status' => 'final'];
    app(Warehouse::class)->submit($owner, 'opening', $base + ['idempotency_key' => (string) Str::uuid(), 'account_code' => 'CASH', 'amount' => '500000']);
    app(Warehouse::class)->submit($owner, 'purchase', $base + ['idempotency_key' => (string) Str::uuid(), 'party_id' => $farmer->id,
        'items' => [['product_grade_id' => $grade->id, 'quantity' => '20', 'price' => '5000', 'price_reason' => 'Harga QA']],
        'weights' => [['product_id' => $product->id, 'gross' => '20', 'tare' => '0']]]);

    return ['cash' => $cash, 'farmer' => $farmer->id, 'customer' => $customer->id, 'product' => $product->id, 'name' => $product->name];
});
echo json_encode($fixture), PHP_EOL;
