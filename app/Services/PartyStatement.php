<?php

namespace App\Services;

use App\Models\Document;
use App\Models\Party;
use App\Support\Decimal;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PartyStatement
{
    public function __construct(private Ledger $ledger) {}

    public function build(Party $party, string $from, string $to): array
    {
        abort_unless(in_array($party->type, ['farmer', 'customer'], true), 404);

        return DB::transaction(function () use ($party, $from, $to) {
            $labels = $party->type === 'farmer'
                ? ['AP_FARMER' => 'Harus dibayar gudang ke petani', 'AR_FARMER' => 'Utang petani ke gudang']
                : ['AR_CUSTOMER' => 'Sisa tagihan toke'];
            $codes = array_keys($labels);
            $types = $party->type === 'farmer' ? ['purchase', 'advance', 'fertilizer', 'farmer_payment', 'farmer_repayment'] : ['sale', 'customer_receipt', 'return'];
            $partyDocuments = fn ($query) => $query->where('party_id', $party->id)->where(fn ($query) => $query->whereIn('type', $types)
                ->orWhere(fn ($query) => $query->where('type', 'opening')->whereIn('payload->account_code', $codes)));
            $documents = Document::whereBetween('operational_date', [$from, $to])
                ->whereExists(fn ($query) => $query->selectRaw('1')->from('journal_entries as j')->whereColumn('j.document_id', 'documents.id'))
                ->where(fn ($query) => $query->where($partyDocuments)->orWhere(fn ($query) => $query->where('type', 'reversal')->whereHas('reference', $partyDocuments)))
                ->with('items.grade.product', 'reference:id,number')->orderBy('operational_date')->orderBy('id')->limit(501)->get();
            if ($documents->count() > 500) {
                throw ValidationException::withMessages(['from' => 'Periode ini berisi lebih dari 500 transaksi. Pilih periode lebih pendek agar pesan dapat diperiksa.']);
            }
            $postings = DB::table('journal_lines as l')->join('journal_entries as j', 'j.id', '=', 'l.journal_entry_id')
                ->whereIn('j.document_id', $documents->pluck('id'))->where('l.party_id', $party->id)->whereIn('l.account_code', $codes)
                ->select('j.document_id', 'l.account_code', 'l.debit', 'l.credit')->get()->groupBy('document_id');
            $categories = DB::table('categories')->whereIn('id', $documents->pluck('category_id')->filter())->pluck('name', 'id');
            $allocations = DB::table('payment_allocations as a')->join('documents as invoice', 'invoice.id', '=', 'a.invoice_id')
                ->whereIn('a.payment_id', $documents->pluck('id'))->select('a.payment_id', 'a.amount', 'invoice.number')->orderBy('a.id')->get()->groupBy('payment_id');
            $before = Carbon::parse($from)->subDay()->toDateString();
            $opening = $this->balances($party, $codes, $before);
            $closing = $this->balances($party, $codes, $to);
            $warehouse = DB::table('settings')->where('key', 'warehouse_name')->value('value') ?: 'Gudang Andra';
            $lines = [$warehouse, $party->type === 'farmer' ? 'REKAP SALDO PETANI' : 'REKAP TAGIHAN TOKE', 'Nama: '.$party->name,
                'Periode: '.$this->date($from).' - '.$this->date($to), '', 'Halo '.$party->name.', berikut rekap catatan kami.', '',
                'SALDO SEBELUM PERIODE (s.d. '.$this->date($before).')'];
            foreach ($labels as $code => $label) {
                $lines[] = $label.': '.$this->money($opening[$code]);
            }
            $lines[] = '';
            $lines[] = 'RINCIAN TRANSAKSI';
            if ($documents->isEmpty()) {
                $lines[] = 'Tidak ada transaksi pada periode ini.';
            }
            foreach ($documents as $document) {
                $lines[] = $this->date($document->operational_date->toDateString()).' | '.$document->number.' | '.config('warehouse.types.'.$document->type);
                if ($document->reference) {
                    $lines[] = ($document->type === 'reversal' ? 'Koreksi atas ' : 'Nota asal: ').$document->reference->number;
                }
                foreach ($document->items as $item) {
                    $lines[] = '- '.$item->grade->label.': '.$this->decimal($item->quantity, 3).' kg x '.$this->money($item->price).' = '.$this->money($item->total);
                }
                $lines = array_merge($lines, $this->paymentLines($document));
                foreach ($allocations->get($document->id, collect()) as $allocation) {
                    $lines[] = 'Penyelesaian nota '.$allocation->number.': '.$this->money((string) $allocation->amount);
                }
                foreach ($postings->get($document->id, collect())->groupBy('account_code') as $code => $entries) {
                    $delta = bcsub(Decimal::sum($entries->pluck('debit')), Decimal::sum($entries->pluck('credit')), 2);
                    if ($code === 'AP_FARMER') {
                        $delta = bcsub('0', $delta, 2);
                    }
                    if (bccomp($delta, '0', 2) === 0) {
                        continue;
                    }
                    $name = match ($code) {
                        'AP_FARMER' => 'Hak petani', 'AR_FARMER' => 'Utang petani', default => 'Tagihan toke'
                    };
                    $lines[] = $name.(bccomp($delta, '0', 2) > 0 ? ' bertambah: ' : ' berkurang: ').$this->money(ltrim($delta, '-'));
                }
                if (isset($categories[$document->category_id])) {
                    $lines[] = 'Keperluan: '.$categories[$document->category_id];
                }
                if ($document->notes) {
                    $lines[] = 'Catatan: '.$document->notes;
                } elseif (! isset($categories[$document->category_id]) && in_array($document->type, ['advance', 'fertilizer'], true)) {
                    $lines[] = 'Keperluan tidak diisi';
                }
                $lines[] = '';
            }
            $lines[] = 'SALDO AKHIR (s.d. '.$this->date($to).')';
            foreach ($labels as $code => $label) {
                $lines[] = $label.': '.$this->money($closing[$code]);
            }
            if ($party->type === 'farmer') {
                $lines[] = 'Hak hasil panen dan utang petani dicatat terpisah. Pemotongan mengikuti kesepakatan yang tercatat.';
            }
            $lines[] = '';
            $lines[] = 'Mohon dicocokkan. Silakan kabari jika ada perbedaan. Terima kasih.';

            return ['text' => implode("\n", $lines), 'opening' => $opening, 'closing' => $closing, 'count' => $documents->count()];
        });
    }

    private function balances(Party $party, array $codes, string $date): array
    {
        $result = [];
        foreach ($codes as $code) {
            $balance = $this->ledger->balance($code, $party->id, through: $date);
            $result[$code] = $code === 'AP_FARMER' ? bcsub('0', $balance, 2) : $balance;
        }

        return $result;
    }

    private function paymentLines(Document $document): array
    {
        $lines = [match ($document->type) {
            'customer_receipt' => 'Uang diterima', 'farmer_payment' => 'Uang dibayar ke petani',
            'advance' => 'Kasbon diberikan', 'fertilizer' => 'Kasbon pupuk', 'farmer_repayment' => 'Pelunasan utang petani',
            default => 'Nilai nota',
        }.': '.$this->money($document->total)];
        if (in_array($document->type, ['purchase', 'sale'], true)) {
            $lines[] = 'Bayar langsung: '.$this->money($document->paid);
        }
        if ($document->type === 'return') {
            $lines[] = 'Uang dikembalikan ke toke: '.$this->money($document->paid);
        }
        if ($document->type === 'customer_receipt' || bccomp($document->deduction, '0', 2) > 0) {
            $lines[] = ($document->type === 'customer_receipt' ? 'Potongan toke: ' : 'Potongan kasbon: ').$this->money($document->deduction);
        }

        return $lines;
    }

    private function date(string $date): string
    {
        return Carbon::parse($date)->format('d/m/Y');
    }

    private function money(string $value): string
    {
        return 'Rp '.$this->decimal($value, 2);
    }

    private function decimal(string $value, int $scale): string
    {
        [$whole, $fraction] = explode('.', bcadd($value, '0', $scale));

        return preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $whole).','.$fraction;
    }
}
