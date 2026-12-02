<?php

namespace App\Services;

use App\Models\Document;
use Illuminate\Support\Facades\DB;

class Payrolls
{
    public const ALLOCATIONS = [
        'warehouse' => 'Gaji gudang',
        'farm_warehouse' => 'Gaji ladang — ditanggung gudang',
        'farm' => 'Gaji ladang — ditanggung ladang',
    ];

    public function label(Document $document): string
    {
        $allocation = $document->payload['payroll_allocation'] ?? null;

        return self::ALLOCATIONS[$allocation] ?? 'Gaji sebelum pemisahan';
    }

    public function rows(array $filters, bool $farm): array
    {
        $from = $filters['from'];
        $to = $filters['to'];
        // Signed allocations retain payments and their corrections on their own dates.
        $payments = DB::table('payment_allocations as a')
            ->join('documents as p', 'p.id', '=', 'a.payment_id')
            ->whereNotNull('p.finalized_at')->where('p.operational_date', '<=', $to)
            ->select('a.invoice_id')
            ->selectRaw('SUM(CASE WHEN p.operational_date < ? THEN a.amount ELSE 0 END) as before_amount', [$from])
            ->selectRaw('SUM(CASE WHEN p.operational_date >= ? THEN a.amount ELSE 0 END) as period_amount', [$from])
            ->groupBy('a.invoice_id');
        $corrections = DB::table('documents')->where('type', 'reversal')->whereNotNull('finalized_at')
            ->select('reference_id')->selectRaw('MIN(operational_date) as reversed_on')->groupBy('reference_id');
        $invoices = Document::query()->with('party')
            ->leftJoinSub($payments, 'payments', 'payments.invoice_id', '=', 'documents.id')
            ->leftJoinSub($corrections, 'corrections', 'corrections.reference_id', '=', 'documents.id')
            ->leftJoin('crop_cycles as c', 'c.id', '=', 'documents.crop_cycle_id')
            ->leftJoin('farms as farm', 'farm.id', '=', 'c.farm_id')
            ->whereNotNull('documents.finalized_at')->where('documents.operational_date', '<=', $to)
            ->where(fn ($query) => $query->where('documents.type', 'payroll')
                ->orWhere(fn ($query) => $query->where('documents.type', 'opening')->where('documents.payload->account_code', 'AP_PAYROLL')))
            ->when($filters['party_id'], fn ($query) => $query->where('documents.party_id', $filters['party_id']))
            ->when($filters['farm_id'] ?? null, fn ($query, $id) => $query->where('farm.id', $id))
            ->when($filters['farm_period_id'] ?? null, fn ($query, $id) => $query->where('c.farm_period_id', $id))
            ->select('documents.*', 'payments.before_amount', 'payments.period_amount', 'corrections.reversed_on', 'farm.name as farm_name', 'farm.id as farm_id')
            ->orderBy('documents.id')->lazy(200);
        $rows = [];
        foreach ($invoices as $invoice) {
            $allocation = $invoice->type === 'payroll' ? ($invoice->payload['payroll_allocation'] ?? 'legacy') : 'legacy';
            if ($farm !== ($allocation === 'farm')) {
                continue;
            }
            $key = $invoice->party_id.':'.$allocation.':'.$invoice->farm_id;
            $rows[$key] ??= [
                'employee' => $invoice->party?->name ?? 'Karyawan lama',
                'farm' => $allocation === 'legacy' ? 'Belum dipisahkan' : ($invoice->farm_name ?? 'Gudang'),
                'payer' => match ($allocation) {
                    'farm' => 'Ladang sendiri', 'legacy' => 'Sebelum pemisahan', default => 'Operasional gudang'
                },
                'opening' => '0.00', 'accrued' => '0.00', 'paid' => '0.00', 'deduction' => '0.00', 'due' => '0.00',
            ];
            $row = &$rows[$key];
            $date = $invoice->operational_date->format('Y-m-d');
            $this->accrual($row, $invoice, $date < $from, '1');
            if ($invoice->reversed_on && $invoice->reversed_on <= $to) {
                $this->accrual($row, $invoice, $invoice->reversed_on < $from, '-1');
            }
            $row['opening'] = bcsub($row['opening'], (string) ($invoice->before_amount ?? '0'), 2);
            $row['paid'] = bcadd($row['paid'], (string) ($invoice->period_amount ?? '0'), 2);
            unset($row);
        }
        foreach ($rows as &$row) {
            $row['due'] = bcsub(bcsub(bcadd($row['opening'], $row['accrued'], 2), $row['paid'], 2), $row['deduction'], 2);
        }
        unset($row);
        $rows = array_filter($rows, fn ($row) => ! $filters['q'] || str_contains(mb_strtolower($row['employee'].' '.$row['farm'].' '.$row['payer']), mb_strtolower($filters['q'])));
        usort($rows, fn ($a, $b) => strnatcasecmp($a['employee'].' '.$a['farm'].' '.$a['payer'], $b['employee'].' '.$b['farm'].' '.$b['payer']));

        return array_values($rows);
    }

    private function accrual(array &$row, Document $invoice, bool $before, string $sign): void
    {
        if ($before) {
            $net = bcsub(bcsub($invoice->total, $invoice->paid, 2), $invoice->deduction, 2);
            $row['opening'] = bcadd($row['opening'], bcmul($net, $sign, 2), 2);

            return;
        }
        $row['accrued'] = bcadd($row['accrued'], bcmul($invoice->total, $sign, 2), 2);
        $row['paid'] = bcadd($row['paid'], bcmul($invoice->paid, $sign, 2), 2);
        $row['deduction'] = bcadd($row['deduction'], bcmul($invoice->deduction, $sign, 2), 2);
    }
}
