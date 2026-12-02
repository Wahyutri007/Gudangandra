<?php

namespace App\Services;

use App\Models\Document;
use App\Support\Decimal as D;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Ledger
{
    public function balance(string $code, ?int $party = null, ?int $cash = null, ?string $through = null, ?int $cycle = null, ?int $grade = null): string
    {
        $q = DB::table('journal_lines as l')->join('journal_entries as j', 'j.id', '=', 'l.journal_entry_id')->where('account_code', $code)
            ->when($party, fn ($q) => $q->where('party_id', $party))->when($cash, fn ($q) => $q->where('cash_account_id', $cash))
            ->when($through, fn ($q) => $q->where('j.operational_date', '<=', $through))->when($cycle, fn ($q) => $q->where('crop_cycle_id', $cycle))->when($grade, fn ($q) => $q->where('product_grade_id', $grade));
        $totals = $q->selectRaw('COALESCE(SUM(debit),0) as debit, COALESCE(SUM(credit),0) as credit')->first();

        return bcsub((string) $totals->debit, (string) $totals->credit, 2);
    }

    public function outstanding(Document $invoice): string
    {
        if ($invoice->status === 'reversed') {
            return '0.00';
        }
        $allocated = D::sum(DB::table('payment_allocations')->where('invoice_id', $invoice->id)->pluck('amount'));

        return bcsub(bcsub(bcsub($invoice->total, $invoice->paid, 2), $invoice->deduction, 2), $allocated, 2);
    }

    public function post(Document $doc, array $lines): void
    {
        $lines = array_values(array_filter($lines, fn ($l) => bccomp($l['debit'] ?? '0', '0', 2) || bccomp($l['credit'] ?? '0', '0', 2)));
        if (bccomp(D::sum(array_column($lines, 'debit')), D::sum(array_column($lines, 'credit')), 2) !== 0) {
            throw new \LogicException('Jurnal tidak seimbang. Transaksi dibatalkan.');
        }
        foreach ($lines as $l) {
            if (bccomp($l['debit'] ?? '0', '0', 2) < 0 || bccomp($l['credit'] ?? '0', '0', 2) < 0) {
                throw new \LogicException('Jurnal negatif.');
            }
            if (($l['account_code'] === 'CASH') && empty($l['cash_account_id'])) {
                throw new \LogicException('Rekening kas wajib.');
            }
        }
        $id = DB::table('journal_entries')->insertGetId(['document_id' => $doc->id, 'operational_date' => $doc->operational_date->toDateString(), 'description' => $doc->number, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($lines as $l) {
            DB::table('journal_lines')->insert(array_merge(['journal_entry_id' => $id, 'debit' => '0', 'credit' => '0'], $l));
        }
        foreach (array_unique(array_filter(array_column($lines, 'cash_account_id'))) as $cash) {
            if (bccomp($this->balance('CASH', cash: (int) $cash), '0', 2) < 0) {
                throw ValidationException::withMessages(['cash_account_id' => 'Uang gudang tidak cukup. Periksa saldo awal atau kurangi pembayaran.']);
            }
        }
        foreach ($lines as $line) {
            $code = $line['account_code'];
            $party = $line['party_id'] ?? null;
            if ($party && (str_starts_with($code, 'AR_') || str_starts_with($code, 'AP_'))) {
                $balance = $this->balance($code, $party);
                if ((str_starts_with($code, 'AR_') && bccomp($balance, '0', 2) < 0) || (str_starts_with($code, 'AP_') && bccomp($balance, '0', 2) > 0)) {
                    throw ValidationException::withMessages(['transaction' => 'Transaksi/koreksi melebihi saldo utang-piutang. Koreksi transaksi penyelesaiannya terlebih dahulu.']);
                }
            }
            if ($code === 'FARM_WIP' && bccomp($this->balance($code, cycle: $line['crop_cycle_id']), '0', 2) < 0) {
                throw ValidationException::withMessages(['transaction' => 'Biaya produksi sudah dipakai panen; koreksi panen terlebih dahulu.']);
            }
        }
    }

    public function line(string $code, string $debit = '0', string $credit = '0', ?int $party = null, ?int $cash = null, ?int $cycle = null): array
    {
        return ['account_code' => $code, 'debit' => $debit, 'credit' => $credit, 'party_id' => $party, 'cash_account_id' => $cash, 'crop_cycle_id' => $cycle];
    }
}
