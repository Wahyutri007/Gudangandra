<?php

namespace App\Services;

use App\Models\Document;
use App\Support\Decimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class Collections
{
    public const PLANS = [
        'evening' => 'Jemput uang malam ini', 'three_deliveries' => 'Setelah 3 kali kirim',
        'flexible' => 'Sesuai kesepakatan', 'date' => 'Pilih tanggal pembayaran',
    ];

    public function invoices(string $direction = 'customer', ?int $party = null, ?string $through = null): Builder
    {
        [$type, $code] = match ($direction) {
            'farmer' => ['purchase', 'AP_FARMER'],
            'employee' => ['payroll', 'AP_PAYROLL'],
            default => ['sale', 'AR_CUSTOMER'],
        };
        $through ??= today()->toDateString();
        $allocated = DB::table('payment_allocations as allocations')
            ->join('documents as payments', 'payments.id', '=', 'allocations.payment_id')
            ->selectRaw('COALESCE(SUM(allocations.amount),0)')
            ->whereColumn('allocations.invoice_id', 'documents.id')
            ->where('payments.operational_date', '<=', $through);

        return Document::with('party')->whereIn('status', ['final', 'reversed'])
            ->where('operational_date', '<=', $through)
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('documents as corrections')
                ->whereColumn('corrections.reference_id', 'documents.id')
                ->where('corrections.type', 'reversal')->where('corrections.status', 'final')
                ->where('corrections.operational_date', '<=', $through))
            ->where(fn ($query) => $query->where('type', $type)->orWhere(fn ($query) => $query->where('type', 'opening')->where('payload->account_code', $code)))
            ->when($party, fn ($query) => $query->where('party_id', $party))
            ->select('documents.*')->selectSub($allocated, 'allocated_amount')
            ->whereRaw('(total - paid - deduction - ('.$allocated->toSql().')) > 0', $allocated->getBindings())
            ->orderBy('operational_date')->orderBy('id');
    }

    public function due(Document $invoice): string
    {
        return bcsub(bcsub(bcsub($invoice->total, $invoice->paid, 2), $invoice->deduction, 2), (string) $invoice->allocated_amount, 2);
    }

    public function groups(string $direction = 'customer', string $search = ''): Collection
    {
        $invoices = $this->invoices($direction)->when($search !== '', fn ($q) => $q->whereHas('party', fn ($q) => $q->where('name', 'like', '%'.$search.'%')))->get();

        return $invoices->groupBy('party_id')->map(function ($rows) use ($direction) {
            $three = $rows->where('collection_plan', 'three_deliveries')->count();
            $overdue = $rows->contains(fn ($row) => $row->due_date && $row->due_date->isBefore(today()));
            $evening = $rows->contains(fn ($row) => $row->collection_plan === 'evening');
            $dateReady = $rows->contains(fn ($row) => $row->due_date && $row->due_date->isSameDay(today()));
            $ready = $overdue || $evening || $dateReady || $three >= 3;
            $label = match (true) {
                $direction === 'farmer' => 'Hak hasil panen belum dibayar',
                $overdue => 'Sudah lewat janji bayar', $three >= 3 => 'Sudah 3 kiriman, siap ditagih',
                $evening => 'Jemput uang malam ini', $dateReady => 'Janji bayar hari ini',
                $three > 0 => $three.' dari 3 kiriman', default => 'Belum dibayar',
            };

            return ['party' => $rows->first()->party, 'invoices' => $rows, 'total' => Decimal::sum($rows->map(fn ($row) => $this->due($row))), 'ready' => $ready, 'label' => $label, 'three' => $three];
        })->sortByDesc('ready')->values();
    }
}
