<?php

use App\Models\Party;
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
if (DB::connection()->getDatabaseName() !== 'gudangandra_preview') {
    throw new RuntimeException('Only the isolated preview database is allowed.');
}

if (($argv[1] ?? '') === 'verify') {
    $farmNames = json_decode($argv[2] ?? '[]', true, 512, JSON_THROW_ON_ERROR);
    $rows = collect(app(Reports::class)->farms(app(Reports::class)->filters([])))->whereIn('farm', $farmNames)->values();
    $employee = Party::where('type', 'employee')->findOrFail($argv[3] ?? 0);
    echo json_encode(['farms' => $rows, 'salary_due' => app(Ledger::class)->balance('AP_PAYROLL', $employee->id),
        'salary_records' => DB::table('documents')->where('type', 'payroll')->where('party_id', $employee->id)->count()], JSON_THROW_ON_ERROR).PHP_EOL;
    exit;
}

$owner = User::where('email', 'browser@gudangandra.test')->where('role', 'owner')->firstOrFail();
$suffix = bin2hex(random_bytes(4));
$farms = [];
foreach (['A', 'B', 'C'] as $letter) {
    $name = 'Ladang '.$letter.' QA '.$suffix;
    $farms[] = ['id' => DB::table('farms')->insertGetId(['name' => $name, 'active' => true, 'created_at' => now(), 'updated_at' => now()]), 'name' => $name];
}
$cash = DB::table('cash_accounts')->where('kind', 'cash')->where('active', true)->value('id');
app(Warehouse::class)->submit($owner, 'opening', ['operational_date' => today()->toDateString(), 'status' => 'final', 'account_code' => 'CASH',
    'amount' => '500000', 'cash_account_id' => $cash, 'idempotency_key' => (string) Str::uuid(), 'notes' => 'QA biaya ladang '.$suffix]);
$employee = Party::create(['type' => 'employee', 'name' => 'Karyawan lintas ladang QA '.$suffix, 'active' => true]);
app(Warehouse::class)->submit($owner, 'payroll', ['operational_date' => today()->toDateString(), 'status' => 'final', 'party_id' => $employee->id,
    'amount' => '100000', 'paid' => '0', 'deduction' => '0', 'idempotency_key' => (string) Str::uuid(), 'notes' => 'Gaji bersama QA '.$suffix]);
echo json_encode(['farms' => $farms, 'employee' => $employee->id,
    'bibit' => DB::table('categories')->where('type', 'farm_expense')->where('name', 'Bibit')->value('id'),
    'pupuk' => DB::table('categories')->where('type', 'farm_expense')->where('name', 'Pupuk')->value('id')], JSON_THROW_ON_ERROR).PHP_EOL;
