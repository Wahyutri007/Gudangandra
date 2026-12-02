<?php

use App\Models\Party;
use App\Models\User;
use App\Services\Ledger;
use App\Services\Warehouse;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (DB::connection()->getDatabaseName() !== 'gudangandra_preview') {
    throw new RuntimeException('Use only the dedicated browser preview database.');
}
$ledger = app(Ledger::class);
if (($argv[1] ?? '') === 'verify') {
    $employee = Party::where('type', 'employee')->where('name', 'like', 'Pekerja gaji QA %')->findOrFail($argv[2] ?? 0);
    $entries = DB::table('journal_lines as l')->join('journal_entries as j', 'j.id', '=', 'l.journal_entry_id')
        ->join('documents as d', 'd.id', '=', 'j.document_id')->where('d.party_id', $employee->id);
    $movement = function (string $code) use ($entries): string {
        $total = (clone $entries)->where('l.account_code', $code)->selectRaw('COALESCE(SUM(l.debit),0) as debit, COALESCE(SUM(l.credit),0) as credit')->first();

        return bcsub((string) $total->debit, (string) $total->credit, 2);
    };
    echo json_encode([
        'cashMovement' => $movement('CASH'),
        'wages' => $ledger->balance('AP_PAYROLL', $employee->id),
        'loan' => $ledger->balance('AR_EMPLOYEE', $employee->id),
        'wageCost' => $movement('OPEX'),
    ], JSON_THROW_ON_ERROR);
    exit;
}
$fixture = DB::transaction(function () {
    $owner = User::where('email', 'browser@gudangandra.test')->where('role', 'owner')->firstOrFail();
    $employee = Party::create(['type' => 'employee', 'name' => 'Pekerja gaji QA '.bin2hex(random_bytes(4)), 'active' => true]);
    $cash = DB::table('cash_accounts')->where('kind', 'cash')->where('active', true)->orderBy('id')->value('id');
    app(Warehouse::class)->submit($owner, 'opening', [
        'operational_date' => today()->toDateString(), 'idempotency_key' => (string) Str::uuid(),
        'status' => 'final', 'account_code' => 'CASH', 'cash_account_id' => $cash, 'amount' => '500000',
        'notes' => 'Saldo fixture gaji pada database preview',
    ]);

    return ['employee' => $employee->name, 'employeeId' => $employee->id, 'cashId' => $cash];
});
echo json_encode($fixture, JSON_THROW_ON_ERROR);
