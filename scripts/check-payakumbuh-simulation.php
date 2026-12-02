<?php

use App\Services\Ledger;
use App\Services\SimulationData;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
SimulationData::assertIsolatedConnection();
$badEntries = DB::table('journal_lines')->select('journal_entry_id')->groupBy('journal_entry_id')->havingRaw('SUM(debit) <> SUM(credit)');
$ledger = app(Ledger::class);
$inventory = (string) DB::table('inventory_lots')->sum('remaining_cost');
$run = DB::table('forecast_runs')->where('status', 'completed')->orderByDesc('id')->first();
$checks = [
    'balanced_journal_entries' => DB::query()->fromSub($badEntries, 'imbalances')->count() === 0,
    'nonnegative_stock' => ! DB::table('inventory_lots')->where(fn ($q) => $q->where('remaining_quantity', '<', 0)->orWhere('remaining_cost', '<', 0))->exists(),
    'inventory_matches_ledger' => bccomp($inventory, $ledger->balance('INVENTORY'), 2) === 0,
    'nonnegative_cash' => bccomp($ledger->balance('CASH'), '0', 2) >= 0,
    'transactions_labelled_simulation' => ! DB::table('documents')->where('notes', 'not like', '%SIMULASI%')->exists(),
    'purchases_have_harvest_numbers' => ! DB::table('document_items as i')->join('documents as d', 'd.id', '=', 'i.document_id')->where('d.type', 'purchase')->whereNull('i.harvest_number')->exists(),
    'no_future_actual_transactions' => ! DB::table('documents')->where('operational_date', '>', today()->toDateString())->exists(),
];
$report = ['type' => 'SIMULASI', 'checks' => $checks,
    'forecast_statuses' => DB::table('price_forecasts')->where('forecast_run_id', $run?->id)->selectRaw('status, COUNT(*) as count')->groupBy('status')->get(),
    'observed_transaction_days' => DB::table('documents')->whereIn('type', ['purchase', 'sale'])->distinct()->count('operational_date'),
    'period' => DB::table('documents')->selectRaw('MIN(operational_date) as first_date, MAX(operational_date) as last_date')->first()];
$json = json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
echo $json.PHP_EOL;
if (in_array(false, $checks, true)) {
    exit(1);
}
$directory = storage_path('app/private/simulation');
file_put_contents($directory.'/verification.json', $json);
if (is_file($directory.'/simulasi-payakumbuh.zip')) {
    $zip = new ZipArchive;
    if ($zip->open($directory.'/simulasi-payakumbuh.zip') !== true) {
        throw new RuntimeException('ZIP simulasi gagal dibuka untuk laporan verifikasi.');
    }
    $zip->addFile($directory.'/verification.json', 'verification.json');
    $zip->close();
}
