<?php

namespace App\Services;

use App\Models\Document;
use App\Support\Decimal as D;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class Reports
{
    public function filters(array $input): array
    {
        $v = validator($input, [
            'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from',
            'month' => 'nullable|date_format:Y-m', 'year' => 'nullable|integer|min:2000|max:2100', 'party_id' => 'nullable|integer|exists:parties,id',
            'period' => 'nullable|in:day,month,range,year', 'day' => 'nullable|date_format:Y-m-d',
            'product_grade_id' => 'nullable|integer|exists:product_grades,id', 'q' => 'nullable|string|max:100',
            'type' => 'nullable|in:'.implode(',', array_keys(config('warehouse.types'))),
            'sort' => 'nullable|in:date,number,total', 'direction' => 'nullable|in:asc,desc',
            'farm_id' => 'nullable|integer|exists:farms,id', 'harvest_number' => 'nullable|integer|between:1,65535',
            'farm_period_id' => 'nullable|integer|exists:farm_periods,id',
        ])->validate();
        $v = array_filter($v, fn ($value) => $value !== null && $value !== '');
        $reportPeriod = $v['period'] ?? (! empty($v['day']) ? 'day' : (! empty($v['month']) ? 'month' : (! empty($v['year']) ? 'year' : null)));
        if ($reportPeriod === 'day') {
            $v['from'] = $v['to'] = $v['day'] ?? $v['from'] ?? today()->toDateString();
            unset($v['month'], $v['year']);
        } elseif ($reportPeriod === 'range') {
            unset($v['day'], $v['month'], $v['year']);
        } elseif ($reportPeriod === 'month') {
            $v['month'] ??= today()->format('Y-m');
            unset($v['day'], $v['year']);
        } elseif ($reportPeriod === 'year') {
            $v['year'] ??= today()->year;
            unset($v['day'], $v['month']);
        }
        if (! empty($v['farm_period_id'])) {
            $period = DB::table('farm_periods')->find($v['farm_period_id']);
            if (! empty($v['farm_id']) && (int) $v['farm_id'] !== (int) $period->farm_id) throw \Illuminate\Validation\ValidationException::withMessages(['farm_period_id' => 'Periode tidak sesuai dengan ladang yang dipilih.']);
            $v['farm_id'] = $period->farm_id;
            $v['from'] ??= $period->started_on;
            $v['to'] ??= today()->toDateString();
        }
        if (! empty($v['month'])) {
            $d = Carbon::createFromFormat('!Y-m', $v['month']);
            $v['from'] = $d->startOfMonth()->toDateString();
            $v['to'] = $d->endOfMonth()->toDateString();
        } elseif (! empty($v['year'])) {
            $v['from'] = $v['year'].'-01-01';
            $v['to'] = $v['year'].'-12-31';
        }

        $v['period'] = $reportPeriod ?? (isset($v['from']) || isset($v['to']) ? (($v['from'] ?? null) === ($v['to'] ?? null) ? 'day' : 'range') : 'month');
        return $v + ['from' => now()->startOfMonth()->toDateString(), 'to' => today()->toDateString(), 'party_id' => null, 'product_grade_id' => null, 'q' => '', 'type' => null, 'sort' => 'date', 'direction' => 'desc'];
    }

    public function documents(array $f)
    {
        return Document::with('party')->select('documents.*')->selectSub(DB::table('categories')->select('name')->whereColumn('categories.id', 'documents.category_id'), 'category_name')->whereBetween('operational_date', [$f['from'], $f['to']])
            ->when($f['party_id'], fn ($q) => $q->where(fn ($q) => $q->where('party_id', $f['party_id'])->orWhere('related_party_id', $f['party_id'])))
            ->when($f['product_grade_id'], fn ($q) => $q->where(fn ($q) => $q->whereHas('items', fn ($q) => $q->where('product_grade_id', $f['product_grade_id']))->orWhereHas('reference.items', fn ($q) => $q->where('product_grade_id', $f['product_grade_id']))))
            ->when($f['type'], fn ($q) => $q->where('type', $f['type']))
            ->when($f['q'], fn ($q) => $q->where(fn ($q) => $q->where('number', 'like', '%'.$f['q'].'%')->orWhere('notes', 'like', '%'.$f['q'].'%')->orWhereHas('party', fn ($q) => $q->where('name', 'like', '%'.$f['q'].'%'))))
            ->orderBy(match ($f['sort']) {
                'number' => 'number','total' => 'total',default => 'operational_date'
            }, $f['direction'])->orderBy('id', $f['direction']);
    }

    public function summary(string $from, string $to, ?int $party = null, ?int $grade = null): array
    {
        $rows = DB::table('journal_lines as l')->join('journal_entries as j', 'j.id', '=', 'l.journal_entry_id')->join('documents as d', 'd.id', '=', 'j.document_id')
            ->whereBetween('j.operational_date', [$from, $to])
            ->when($party, fn ($q) => $q->where(fn ($q) => $q->where('d.party_id', $party)->orWhere('d.related_party_id', $party)))
            ->when($grade, fn ($q) => $q->where('l.product_grade_id', $grade))
            ->selectRaw('l.account_code, SUM(l.debit) as debit, SUM(l.credit) as credit')->groupBy('l.account_code')->get()->keyBy('account_code');
        $net = fn ($code) => bcsub((string) ($rows[$code]->debit ?? '0'), (string) ($rows[$code]->credit ?? '0'), 2);
        $revenue = bcsub('0', $net('REVENUE'), 2);
        $cogs = $net('COGS');
        $loss = $net('LOSS');
        $opex = $net('OPEX');
        $ledger = app(Ledger::class);
        $cash = DB::table('cash_accounts')->get()->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'balance' => $ledger->balance('CASH', cash: $c->id, through: $to)])->all();
        $cashTotals = DB::table('journal_lines as l')->join('journal_entries as j', 'j.id', '=', 'l.journal_entry_id')->where('account_code', 'CASH')->whereBetween('j.operational_date', [$from, $to])->selectRaw('COALESCE(SUM(debit),0) as incoming, COALESCE(SUM(credit),0) as outgoing')->first();
        $purchaseTotals = DB::table('journal_lines as l')->join('journal_entries as j', 'j.id', '=', 'l.journal_entry_id')->join('documents as d', 'd.id', '=', 'j.document_id')
            ->whereBetween('j.operational_date', [$from, $to])->whereIn('l.account_code', ['INVENTORY', 'LOSS'])
            ->where(fn ($q) => $q->where('d.type', 'purchase')->orWhere(fn ($q) => $q->where('d.type', 'reversal')->whereExists(fn ($sub) => $sub->selectRaw('1')->from('documents as original')->whereColumn('original.id', 'd.reference_id')->where('original.type', 'purchase'))))
            ->when($party, fn ($q) => $q->where('d.party_id', $party))->when($grade, fn ($q) => $q->where('l.product_grade_id', $grade))
            ->selectRaw('COALESCE(SUM(l.debit),0) as debit, COALESCE(SUM(l.credit),0) as credit')->first();

        return ['revenue' => $revenue, 'cogs' => $cogs, 'gross_profit' => bcsub($revenue, $cogs, 2), 'loss' => $loss, 'opex' => $opex, 'net_profit' => bcsub(bcsub(bcsub($revenue, $cogs, 2), $loss, 2), $opex, 2),
            'cash' => $cash, 'cash_balance' => D::sum(array_column($cash, 'balance')), 'cash_in' => (string) $cashTotals->incoming, 'cash_out' => (string) $cashTotals->outgoing,
            'inventory' => $ledger->balance('INVENTORY', through: $to, grade: $grade), 'customer_receivable' => $ledger->balance('AR_CUSTOMER', $party, through: $to),
            'farmer_receivable' => $ledger->balance('AR_FARMER', $party, through: $to), 'farmer_payable' => bcsub('0', $ledger->balance('AP_FARMER', $party, through: $to), 2),
            'vendor_payable' => bcsub('0', $ledger->balance('AP_VENDOR', $party, through: $to), 2), 'payroll_payable' => bcsub('0', $ledger->balance('AP_PAYROLL', $party, through: $to), 2),
            'farm_wip' => $ledger->balance('FARM_WIP', through: $to),
            'purchases' => bcsub((string) $purchaseTotals->debit, (string) $purchaseTotals->credit, 2)];
    }

    public function stock(string $through, ?int $grade = null, ?int $party = null, array $filters = [])
    {
        return $this->stockMovements($through, $grade, $party, $filters)
            ->selectRaw('lot.id, p.name as product, g.name as grade, p.aging_days, lot.received_on, source.number as source, party.name as farmer, SUM(m.quantity) as quantity, SUM(m.cost) as value')
            ->groupBy('lot.id', 'p.name', 'g.name', 'p.aging_days', 'lot.received_on', 'source.number', 'party.name')->havingRaw('SUM(m.quantity) > 0 OR SUM(m.cost) <> 0')->orderBy(match ($filters['sort'] ?? 'date') {
                'total' => 'value','number' => 'source',default => 'lot.received_on'
            }, $filters['direction'] ?? 'asc')->orderBy('lot.id');
    }

    private function stockMovements(string $through, ?int $grade, ?int $party, array $filters)
    {
        return DB::table('inventory_movements as m')->join('documents as d', 'd.id', '=', 'm.document_id')->join('inventory_lots as lot', 'lot.id', '=', 'm.inventory_lot_id')
            ->join('document_items as i', 'i.id', '=', 'lot.document_item_id')->join('documents as source', 'source.id', '=', 'i.document_id')
            ->join('product_grades as g', 'g.id', '=', 'lot.product_grade_id')->join('products as p', 'p.id', '=', 'g.product_id')->leftJoin('parties as party', 'party.id', '=', 'source.party_id')
            ->where('d.operational_date', '<=', $through)->when($grade, fn ($q) => $q->where('g.id', $grade))->when($party, fn ($q) => $q->where('source.party_id', $party))
            ->when($filters['q'] ?? null, fn ($q) => $q->where(fn ($q) => $q->where('p.name', 'like', '%'.$filters['q'].'%')->orWhere('source.number', 'like', '%'.$filters['q'].'%')->orWhere('party.name', 'like', '%'.$filters['q'].'%')))
            ->when($filters['type'] ?? null, fn ($q) => $q->where('source.type', $filters['type']));
    }

    public function stockDay(string $date, ?int $grade = null, ?int $party = null, array $filters = []): array
    {
        $kind = "CASE WHEN d.type = 'reversal' THEN original.type ELSE d.type END";
        $categories = [
            'received_quantity' => ["$kind IN ('purchase','harvest','opening')", 'm.quantity'],
            'sold_quantity' => ["$kind = 'sale'", '-m.quantity'],
            'lost_quantity' => ["$kind IN ('loss','write_down')", '-m.quantity'],
            'other_quantity' => ["$kind NOT IN ('purchase','harvest','opening','sale','loss','write_down')", 'm.quantity'],
            'loss_value' => ["$kind IN ('loss','write_down')", '-m.cost'],
        ];
        $query = $this->stockMovements($date, $grade, $party, $filters)
            ->leftJoin('documents as original', 'original.id', '=', 'd.reference_id')
            ->select('p.id as product_id', 'g.id as product_grade_id', 'p.name as product', 'g.name as grade', 'p.active as product_active', 'g.active as grade_active')
            ->selectRaw('ROUND(SUM(CASE WHEN d.operational_date < ? THEN m.quantity ELSE 0 END),3) as opening_quantity', [$date])
            ->selectRaw('ROUND(SUM(m.quantity),3) as remaining_quantity, ROUND(SUM(m.cost),2) as remaining_value');
        foreach ($categories as $column => [$condition, $amount]) {
            $scale = $column === 'loss_value' ? 2 : 3;
            $query->selectRaw("ROUND(SUM(CASE WHEN d.operational_date = ? AND $condition THEN $amount ELSE 0 END),$scale) as $column", [$date]);
        }
        $rows = $query->groupBy('p.id', 'g.id', 'p.name', 'g.name', 'p.active', 'g.active')
            ->havingRaw('ROUND(SUM(m.quantity),3) <> 0 OR ROUND(SUM(m.cost),2) <> 0 OR SUM(CASE WHEN d.operational_date = ? THEN ABS(m.quantity) + ABS(m.cost) ELSE 0 END) <> 0', [$date])
            ->orderBy('p.name')->orderBy('g.name')->get();
        $scales = ['opening_quantity' => 3, 'received_quantity' => 3, 'sold_quantity' => 3, 'lost_quantity' => 3, 'other_quantity' => 3, 'remaining_quantity' => 3, 'remaining_value' => 2, 'loss_value' => 2];
        $totals = [];
        foreach ($scales as $column => $scale) {
            foreach ($rows as $row) {
                $row->$column = D::round((string) $row->$column, $scale);
            }
            $totals[$column] = D::sum($rows->pluck($column), $scale);
        }

        return ['date' => $date, 'rows' => $rows, 'totals' => $totals];
    }

    public function exportRows(string $mode, array $f): \Generator
    {
        if ($mode === 'operations') {
            yield ['Nomor', 'Tanggal', 'Keperluan', 'Karyawan / pihak', 'Tempat', 'Biaya (Rp)', 'Catatan'];
            foreach ($this->window($this->operations($f), $f)->cursor() as $row) {
                yield [$row->number, $row->operational_date, $row->category, $row->party, $row->farm ?? 'Gudang', D::round((string) $row->amount), $row->notes];
            }
        } elseif ($mode === 'harvests') {
            yield ['Nomor', 'Tanggal', 'Ladang', 'Sayur', 'Panen ke', 'Masuk stok (kg)', 'Reject / susut (kg)', 'Nilai transfer (Rp)'];
            foreach ($this->window($this->harvests($f), $f)->cursor() as $row) {
                yield [$row->number, $row->operational_date, $row->farm, $row->product, $row->harvest_number, $row->quantity, $row->rejected, $row->cost];
            }
        } elseif ($mode === 'stock') {
            yield ['Batch', 'Sayur', 'Grade', 'Diterima', 'Asal', 'Petani', 'Berat (kg)', 'Nilai (Rp)'];
            foreach ($this->window($this->stock($f['to'], $f['product_grade_id'], $f['party_id'], $f), $f)->cursor() as $r) {
                yield [$r->id, $r->product, $r->grade, $r->received_on, $r->source, $r->farmer, $r->quantity, $r->value];
            }
        } elseif ($mode === 'financial') {
            yield ['Keterangan', 'Nilai (Rp)'];
            $s = $this->summary($f['from'], $f['to'], $f['party_id'], $f['product_grade_id']);
            foreach (['revenue' => 'Penjualan bersih', 'cogs' => 'HPP', 'gross_profit' => 'Laba kotor', 'loss' => 'Kerugian stok', 'opex' => 'Biaya operasional', 'net_profit' => ($f['product_grade_id'] ? 'Kontribusi produk sebelum biaya umum' : 'Laba bersih'), 'cash_in' => 'Kas masuk termasuk transfer', 'cash_out' => 'Kas keluar termasuk transfer', 'cash_balance' => 'Kas dan bank akhir seluruh rekening', 'inventory' => 'Persediaan akhir', 'customer_receivable' => 'Piutang toke', 'farmer_receivable' => 'Piutang petani', 'farmer_payable' => 'Utang hasil panen', 'vendor_payable' => 'Utang toko', 'payroll_payable' => 'Utang gaji', 'farm_wip' => 'Biaya ladang belum ditransfer'] as $key => $label) {
                yield [$label, $s[$key]];
            }
        } elseif (in_array($mode, ['payroll_warehouse', 'payroll_farm'], true)) {
            yield ['Karyawan', 'Tempat bekerja', 'Penanggung biaya', 'Saldo awal', 'Gaji dicatat', 'Dibayar', 'Potongan kasbon', 'Belum diambil'];
            foreach (app(Payrolls::class)->rows($f, $mode === 'payroll_farm') as $row) {
                yield array_values($row);
            }
        } elseif ($mode === 'farms') {
            yield ['Ladang', 'Rincian kategori biaya', 'Biaya ladang periode', 'Panen periode (kg)', 'Biaya ditransfer periode', 'Biaya / kg panen periode', 'Penjualan asal ladang', 'HPP terjual', 'Kerugian stok', 'Hasil sebelum biaya umum gudang', 'Biaya belum ditransfer'];
            foreach ($this->farms($f) as $r) {
                unset($r['farm_id']);
                yield array_values($r);
            }
        } elseif ($mode === 'loss') {
            yield ['Nomor', 'Tanggal', 'Batch', 'Sayur', 'Grade', 'Asal petani', 'Perubahan berat (kg)', 'Kerugian (Rp)', 'Alasan'];
            foreach ($this->window($this->losses($f), $f)->cursor() as $r) {
                yield [$r->number, $r->operational_date, $r->batch, $r->product, $r->grade, $r->farmer, $r->quantity, $r->loss, $r->notes];
            }
        } elseif ($mode === 'items') {
            yield ['Nomor', 'Tanggal', 'Jenis', 'Pihak', 'Sayur', 'Grade', 'Status barang', 'Berat (kg)', 'Harga / kg', 'Nilai', 'HPP', 'Margin'];
            $q = $this->documents($f)->whereNotNull('finalized_at')->with('items.grade.product', 'reference.items.grade.product');
            foreach ($this->records($q, $f) as $doc) {
                $source = $doc->type === 'reversal' ? $doc->reference : $doc;
                $sign = $doc->type === 'reversal' ? ($source?->type === 'return' ? '1' : '-1') : ($doc->type === 'return' ? '-1' : '1');
                foreach ($source?->items ?? [] as $i) {
                    if ($f['product_grade_id'] && $i->product_grade_id != $f['product_grade_id']) {
                        continue;
                    }
                    $margin = in_array($source->type, ['sale', 'return']) ? bcmul(bcsub($i->total, $i->cost, 2), $sign, 2) : '';
                    yield [$doc->number, $doc->operational_date->format('Y-m-d'), config('warehouse.types.'.$doc->type), $doc->party?->name, $i->grade->product->name, $i->grade->name, $i->disposition, bcmul($i->quantity, $sign, 3), $i->price, bcmul($i->total, $sign, 2), bcmul($i->cost, $sign, 2), $margin];
                }
            }
        } elseif ($mode === 'sorting') {
            yield ['Nomor', 'Tanggal', 'Petani', 'Sayur', 'Kotor (kg)', 'Tara (kg)', 'Netto (kg)', 'Layak jual (kg)', 'Reject (kg)', 'Susut (kg)', 'Layak jual (%)'];
            foreach ($this->records($this->documents($f)->where('type', 'purchase')->whereNotNull('finalized_at')->with('weighings', 'items.grade.product'), $f) as $doc) {
                foreach ($doc->weighings->groupBy('product_id') as $id => $weights) {
                    $items = $doc->items->filter(fn ($i) => $i->grade->product_id == (int) $id);
                    if ($f['product_grade_id'] && ! $items->contains('product_grade_id', $f['product_grade_id'])) {
                        continue;
                    }
                    $net = D::sum($weights->pluck('net'), 3);
                    $good = D::sum($items->where('disposition', 'saleable')->pluck('quantity'), 3);
                    yield [$doc->number, $doc->operational_date->format('Y-m-d'), $doc->party?->name, $items->first()?->grade->product->name, D::sum($weights->pluck('gross'), 3), D::sum($weights->pluck('tare'), 3), $net, $good, D::sum($items->where('disposition', 'reject')->pluck('quantity'), 3), D::sum($items->where('disposition', 'shrink')->pluck('quantity'), 3), bccomp($net, '0', 3) > 0 ? D::round(bcdiv(bcmul($good, '100', 5), $net, 5)) : '0'];
                }
            }
        } elseif ($mode === 'ledger') {
            yield ['Nomor', 'Tanggal', 'Akun', 'Pihak', 'Kas / bank', 'Debit', 'Kredit'];
            foreach ($this->window($this->journal($f), $f)->cursor() as $r) {
                yield [$r->number, $r->operational_date, $r->account, $r->party, $r->cash, $r->debit, $r->credit];
            }
        } else {
            yield ['Nomor', 'Tanggal', 'Jenis', 'Pihak', 'Status', 'Nilai (Rp)', 'Dibayar langsung', 'Potongan', 'HPP / biaya', 'Catatan'];
            foreach ($this->records($this->documents($f), $f) as $r) {
                yield [$r->number, $r->operational_date->format('Y-m-d'), config('warehouse.types.'.$r->type), $r->party?->name, $r->status, $r->total, $r->paid, $r->deduction, $r->cost, $r->notes];
            }
        }
    }

    private function window($query, array $f)
    {
        return isset($f['_page']) ? $query->forPage($f['_page'], 30) : $query;
    }

    private function records($query, array $f)
    {
        return isset($f['_page']) ? $query->forPage($f['_page'], 30)->get() : $query->lazy(200);
    }

    public function countRows(string $mode, array $f): int
    {
        return match ($mode) {
            'operations' => $this->operations($f)->count(),
            'harvests' => $this->harvests($f)->getCountForPagination(),
            'transactions' => $this->documents($f)->count(),
            'items' => $this->documents($f)->whereNotNull('finalized_at')->count(),
            'sorting' => $this->documents($f)->where('type', 'purchase')->whereNotNull('finalized_at')->count(),
            'stock' => $this->stock($f['to'], $f['product_grade_id'], $f['party_id'], $f)->getCountForPagination(),
            'loss' => $this->losses($f)->count(), 'ledger' => $this->journal($f)->count(),
            'farms' => count($this->farms($f)),
            'payroll_warehouse', 'payroll_farm' => count(app(Payrolls::class)->rows($f, $mode === 'payroll_farm')),
            default => 16,
        };
    }

    public function journal(array $f)
    {
        return DB::table('journal_lines as l')->join('journal_entries as j', 'j.id', '=', 'l.journal_entry_id')->join('documents as d', 'd.id', '=', 'j.document_id')->join('ledger_accounts as a', 'a.code', '=', 'l.account_code')->leftJoin('parties as p', 'p.id', '=', 'l.party_id')->leftJoin('cash_accounts as c', 'c.id', '=', 'l.cash_account_id')
            ->whereBetween('j.operational_date', [$f['from'], $f['to']])->when($f['party_id'], fn ($q) => $q->where('l.party_id', $f['party_id']))->when($f['product_grade_id'], fn ($q) => $q->where('l.product_grade_id', $f['product_grade_id']))->when($f['type'], fn ($q) => $q->where('d.type', $f['type']))->when($f['q'], fn ($q) => $q->where(fn ($q) => $q->where('d.number', 'like', '%'.$f['q'].'%')->orWhere('a.name', 'like', '%'.$f['q'].'%')->orWhere('p.name', 'like', '%'.$f['q'].'%')))
            ->select('d.number', 'j.operational_date', 'a.name as account', 'p.name as party', 'c.name as cash', 'l.debit', 'l.credit')->orderBy(match ($f['sort']) {
                'number' => 'd.number','total' => 'l.debit',default => 'j.operational_date'
            }, $f['direction'])->orderBy('l.id');
    }

    public function operations(array $f)
    {
        return DB::table('journal_lines as l')->join('journal_entries as j', 'j.id', '=', 'l.journal_entry_id')
            ->join('documents as d', 'd.id', '=', 'j.document_id')
            ->join('documents as source', 'source.id', '=', DB::raw("CASE WHEN d.type='reversal' THEN d.reference_id ELSE d.id END"))
            ->leftJoin('categories as category', 'category.id', '=', 'source.category_id')
            ->leftJoin('parties as party', 'party.id', '=', 'source.party_id')
            ->leftJoin('crop_cycles as cycle', 'cycle.id', '=', 'source.crop_cycle_id')->leftJoin('farms as farm', 'farm.id', '=', 'cycle.farm_id')
            ->where('l.account_code', 'OPEX')->whereBetween('j.operational_date', [$f['from'], $f['to']])
            ->when($f['party_id'], fn ($query) => $query->where('source.party_id', $f['party_id']))
            ->when($f['type'], fn ($query) => $query->where('source.type', $f['type']))
            ->when($f['q'], fn ($query) => $query->where(fn ($query) => $query->where('d.number', 'like', '%'.$f['q'].'%')->orWhere('party.name', 'like', '%'.$f['q'].'%')->orWhere('category.name', 'like', '%'.$f['q'].'%')->orWhere('d.notes', 'like', '%'.$f['q'].'%')))
            ->select('d.number', 'j.operational_date', 'party.name as party', 'farm.name as farm', 'd.notes')
            ->selectRaw("CASE WHEN source.type='payroll' THEN 'Gaji karyawan' ELSE COALESCE(category.name,'Biaya operasional') END as category, l.debit - l.credit as amount")
            ->orderBy(match ($f['sort']) { 'number' => 'd.number', 'total' => 'amount', default => 'j.operational_date' }, $f['direction'])->orderBy('l.id', $f['direction']);
    }

    public function harvests(array $f)
    {
        return app(FarmDashboard::class)->harvests($f)
            ->when($f['q'], fn ($query) => $query->where(fn ($query) => $query->where('posted.number', 'like', '%'.$f['q'].'%')->orWhere('farm.name', 'like', '%'.$f['q'].'%')->orWhere('p.name', 'like', '%'.$f['q'].'%')));
    }

    public function losses(array $f)
    {
        $base = DB::table('inventory_movements as m')->join('documents as d', 'd.id', '=', 'm.document_id')->join('inventory_lots as lot', 'lot.id', '=', 'm.inventory_lot_id')->join('document_items as i', 'i.id', '=', 'lot.document_item_id')->join('documents as origin', 'origin.id', '=', 'i.document_id')->join('product_grades as g', 'g.id', '=', 'lot.product_grade_id')->join('products as p', 'p.id', '=', 'g.product_id')->leftJoin('parties as farmer', 'farmer.id', '=', 'origin.party_id')
            ->where(fn ($q) => $q->whereIn('d.type', ['loss', 'write_down', 'adjustment'])->orWhere(fn ($q) => $q->where('d.type', 'reversal')->whereExists(fn ($s) => $s->selectRaw('1')->from('documents as old')->whereColumn('old.id', 'd.reference_id')->whereIn('old.type', ['loss', 'write_down', 'adjustment']))))
            ->whereBetween('d.operational_date', [$f['from'], $f['to']])->when($f['party_id'], fn ($q) => $q->where('origin.party_id', $f['party_id']))->when($f['product_grade_id'], fn ($q) => $q->where('g.id', $f['product_grade_id']))
            ->selectRaw('d.number,d.operational_date,lot.id as batch,p.name as product,g.name as grade,farmer.name as farmer,m.quantity,-m.cost as loss,d.notes');
        $reject = DB::table('documents as d')->join('documents as origin', function ($j) {
            $j->on('origin.id', '=', DB::raw("CASE WHEN d.type = 'reversal' THEN d.reference_id ELSE d.id END"));
        })->join('document_items as i', 'i.document_id', '=', 'origin.id')->join('product_grades as g', 'g.id', '=', 'i.product_grade_id')->join('products as p', 'p.id', '=', 'g.product_id')->leftJoin('parties as farmer', 'farmer.id', '=', 'origin.party_id')
            ->where('origin.type', 'purchase')->whereIn('d.type', ['purchase', 'reversal'])->whereNotNull('d.finalized_at')->where('i.disposition', '!=', 'saleable')->where('i.total', '>', 0)->whereBetween('d.operational_date', [$f['from'], $f['to']])->when($f['party_id'], fn ($q) => $q->where('origin.party_id', $f['party_id']))->when($f['product_grade_id'], fn ($q) => $q->where('g.id', $f['product_grade_id']))
            ->selectRaw("d.number,d.operational_date,NULL as batch,p.name as product,g.name as grade,farmer.name as farmer,CASE WHEN d.type='reversal' THEN i.quantity ELSE -i.quantity END as quantity,CASE WHEN d.type='reversal' THEN -i.total ELSE i.total END as loss,d.notes");

        return DB::query()->fromSub($base->unionAll($reject), 'losses')->when($f['q'], fn ($q) => $q->where(fn ($q) => $q->where('notes', 'like', '%'.$f['q'].'%')->orWhere('farmer', 'like', '%'.$f['q'].'%')->orWhere('product', 'like', '%'.$f['q'].'%')))->orderBy(match ($f['sort']) {
            'total' => 'loss','number' => 'number',default => 'operational_date'
        }, $f['direction']);
    }

    public function farms(array $f): array
    {
        $cycles = DB::table('crop_cycles as c')->join('farms as farm', 'farm.id', '=', 'c.farm_id')
            ->when($f['farm_id'] ?? null, fn ($query, $id) => $query->where('farm.id', $id))
            ->when($f['farm_period_id'] ?? null, fn ($query, $id) => $query->where('c.farm_period_id', $id))->select('c.*', 'farm.name as farm')->get();
        $result = [];
        $categoryNames = DB::table('categories')->pluck('name', 'id');
        $categoryNames['payroll'] = 'Gaji karyawan';
        $categoryTotals = [];
        foreach ($cycles as $c) {
            $result[$c->id] = ['farm' => $c->farm, 'cycle' => $c->name, 'started_on' => $c->started_on, 'production' => '0.00', 'harvest' => '0.000', 'transferred' => '0.00', 'per_kg' => '0.00', 'revenue' => '0.00', 'cogs' => '0.00', 'loss' => '0.00', 'profit' => '0.00', 'wip' => app(Ledger::class)->balance('FARM_WIP', through: $f['to'], cycle: $c->id)];
        }
        $docs = Document::whereNotNull('finalized_at')->whereBetween('operational_date', [$f['from'], $f['to']])->whereIn('type', ['farm_expense', 'farm_close', 'payroll', 'harvest', 'sale', 'return', 'loss', 'adjustment', 'write_down', 'reversal'])->with('items', 'reference.items')->orderBy('id')->lazy(100);
        foreach ($docs as $posted) {
            $doc = $posted->type === 'reversal' ? $posted->reference : $posted;
            if (! $doc) {
                continue;
            }
            $sign = $posted->type === 'reversal' ? '-1' : '1';
            $id = $doc->crop_cycle_id;
            if ($id && isset($result[$id]) && $doc->type === 'farm_close') $result[$id]['loss'] = bcadd($result[$id]['loss'], bcmul($doc->total, $sign, 2), 2);
            if ($id && isset($result[$id]) && $doc->type === 'payroll' && ($doc->payload['payroll_allocation'] ?? null) === 'farm') {
                $wage = bcmul($doc->total, $sign, 2);
                $result[$id]['production'] = bcadd($result[$id]['production'], $wage, 2);
                $categoryTotals[$id]['payroll'] = bcadd($categoryTotals[$id]['payroll'] ?? '0', $wage, 2);
            }
            if ($id && isset($result[$id]) && in_array($doc->type, ['farm_expense', 'harvest'])) {
                if ($doc->type === 'farm_expense') {
                    $result[$id]['production'] = bcadd($result[$id]['production'], bcmul($doc->total, $sign, 2), 2);
                    $categoryTotals[$id][$doc->category_id] = bcadd($categoryTotals[$id][$doc->category_id] ?? '0', bcmul($doc->total, $sign, 2), 2);
                } else {
                    $result[$id]['transferred'] = bcadd($result[$id]['transferred'], bcmul($doc->cost, $sign, 2), 2);
                    $result[$id]['loss'] = bcadd($result[$id]['loss'], bcmul(bcsub($doc->total, $doc->cost, 2), $sign, 2), 2);
                    $result[$id]['harvest'] = bcadd($result[$id]['harvest'], bcmul(D::sum($doc->items->where('disposition', 'saleable')->pluck('quantity'), 3), $sign, 3), 3);
                }
            }
            if (in_array($doc->type, ['sale', 'return'])) {
                foreach ($doc->items as $item) {
                    $moves = $this->farmMovements($doc->id, $item->id);
                    $quantity = D::sum($moves->map(fn ($m) => ltrim($m->quantity, '-')), 3);
                    $left = $item->total;
                    foreach ($moves as $index => $m) {
                        $amount = $index === $moves->count() - 1 ? $left : D::round(bcdiv(bcmul($item->total, ltrim($m->quantity, '-'), 8), $quantity, 8));
                        $left = bcsub($left, $amount, 2);
                        if (! $m->crop_cycle_id || ! isset($result[$m->crop_cycle_id])) {
                            continue;
                        }
                        $revenueSign = $doc->type === 'return' ? bcmul($sign, '-1', 0) : $sign;
                        $result[$m->crop_cycle_id]['revenue'] = bcadd($result[$m->crop_cycle_id]['revenue'], bcmul($amount, $revenueSign, 2), 2);
                        $result[$m->crop_cycle_id]['cogs'] = bcadd($result[$m->crop_cycle_id]['cogs'], bcmul(bcsub('0', $m->cost, 2), $sign, 2), 2);
                    }
                }
            }
            if (in_array($doc->type, ['loss', 'adjustment', 'write_down'])) {
                foreach ($this->farmMovements($doc->id) as $m) {
                    if ($m->crop_cycle_id && isset($result[$m->crop_cycle_id])) {
                        $result[$m->crop_cycle_id]['loss'] = bcadd($result[$m->crop_cycle_id]['loss'], bcmul(bcsub('0', $m->cost, 2), $sign, 2), 2);
                    }
                }
            }
        }
        $discounts = DB::table('journal_lines as l')->join('journal_entries as j', 'j.id', '=', 'l.journal_entry_id')
            ->join('documents as d', 'd.id', '=', 'j.document_id')->leftJoin('documents as original', 'original.id', '=', 'd.reference_id')
            ->whereBetween('j.operational_date', [$f['from'], $f['to']])->where('l.account_code', 'REVENUE')->whereNotNull('l.crop_cycle_id')
            ->where(fn ($query) => $query->where('d.type', 'customer_receipt')->orWhere(fn ($query) => $query->where('d.type', 'reversal')->where('original.type', 'customer_receipt')))
            ->select('l.crop_cycle_id')->selectRaw('ROUND(SUM(l.debit - l.credit),2) as amount')->groupBy('l.crop_cycle_id')->get();
        foreach ($discounts as $discount) {
            if (isset($result[$discount->crop_cycle_id])) $result[$discount->crop_cycle_id]['revenue'] = bcsub($result[$discount->crop_cycle_id]['revenue'], (string) $discount->amount, 2);
        }
        foreach ($result as &$r) {
            $r['per_kg'] = bccomp($r['harvest'], '0', 3) > 0 ? D::round(bcdiv($r['transferred'], $r['harvest'], 8)) : '0.00';
            $r['profit'] = bcsub(bcsub($r['revenue'], $r['cogs'], 2), $r['loss'], 2);
        }
        unset($r);

        $grouped = [];
        $breakdowns = [];
        $cycleFarms = $cycles->pluck('farm_id', 'id');
        foreach ($result as $cycleId => $row) {
            $farmId = $cycleFarms[$cycleId];
            $grouped[$farmId] ??= ['farm' => $row['farm'], 'categories' => '', 'production' => '0.00', 'harvest' => '0.000', 'transferred' => '0.00', 'per_kg' => '0.00', 'revenue' => '0.00', 'cogs' => '0.00', 'loss' => '0.00', 'profit' => '0.00', 'wip' => '0.00'];
            foreach (['production', 'harvest', 'transferred', 'revenue', 'cogs', 'loss', 'profit', 'wip'] as $key) {
                $grouped[$farmId][$key] = bcadd($grouped[$farmId][$key], $row[$key], $key === 'harvest' ? 3 : 2);
            }
            foreach ($categoryTotals[$cycleId] ?? [] as $category => $amount) {
                $breakdowns[$farmId][$category] = bcadd($breakdowns[$farmId][$category] ?? '0', $amount, 2);
            }
        }
        foreach ($grouped as $farmId => &$row) {
            $row['per_kg'] = bccomp($row['harvest'], '0', 3) > 0 ? D::round(bcdiv($row['transferred'], $row['harvest'], 8)) : '0.00';
            $labels = [];
            foreach ($breakdowns[$farmId] ?? [] as $category => $amount) {
                if (bccomp($amount, '0', 2) !== 0) $labels[] = ($categoryNames[$category] ?? 'Lainnya').': Rp '.number_format((float) $amount, 2, ',', '.');
            }
            $row['categories'] = implode('; ', $labels);
            $row['farm_id'] = (int) $farmId;
        }
        unset($row);

        return array_values(array_filter($grouped, fn ($row) => ! $f['q'] || str_contains(mb_strtolower($row['farm']), mb_strtolower($f['q']))));
    }

    private function farmMovements(int $doc, ?int $item = null)
    {
        return DB::table('inventory_movements as m')->join('inventory_lots as lot', 'lot.id', '=', 'm.inventory_lot_id')->join('document_items as source_item', 'source_item.id', '=', 'lot.document_item_id')->join('documents as source', 'source.id', '=', 'source_item.document_id')->where('m.document_id', $doc)->when($item, fn ($q) => $q->where('m.document_item_id',$item))->select('m.*','source.crop_cycle_id')->orderBy('m.id')->get();
    }
}
