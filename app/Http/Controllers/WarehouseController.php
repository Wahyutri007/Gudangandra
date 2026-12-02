<?php

namespace App\Http\Controllers;

use App\Models\DailyClosing;
use App\Models\Document;
use App\Models\Product;
use App\Services\Collections;
use App\Services\Closing;
use App\Services\Ledger;
use App\Services\Reports;
use App\Services\Warehouse;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class WarehouseController extends Controller
{
    public function dashboard(Request $r, Reports $reports)
    {
        $date = today()->toDateString();
        $summary = $reports->summary($date, $date);
        $recent = Document::with('party')->when($r->user()->isCashier(), fn ($q) => $q->whereIn('type', config('warehouse.warehouse_types')))->orderByDesc('id')->limit(8)->get();
        $stock = $reports->stock($date)->get();
        $aging = $stock->filter(fn ($r) => Carbon::parse($r->received_on)->diffInDays(today()) >= $r->aging_days);
        $draftCounts = Document::whereIn('status', ['draft', 'waiting'])
            ->when($r->user()->isCashier(), fn ($q) => $q->whereIn('type', config('warehouse.warehouse_types')))
            ->selectRaw('type, COUNT(*) as total')->groupBy('type')->pluck('total', 'type');
        $drafts = $draftCounts->sum();
        $unverified = DailyClosing::whereIn('status', ['auto_unverified', 'review', 'manual'])->whereNull('verified_at')->count();
        $chart = collect(range(6, 0))->map(function ($i) use ($reports) {
            $d = today()->subDays($i)->toDateString();
            $s = $reports->summary($d, $d);

            return ['label' => Carbon::parse($d)->format('d/m'), 'revenue' => $s['revenue'], 'profit' => $s['net_profit']];
        });

        $products = Product::where('active', true)->with('grades')->orderBy('name')->get();
        $productStocks = DB::table('inventory_lots as l')->join('product_grades as g', 'g.id', '=', 'l.product_grade_id')->where('l.received_on', '<=', $date)->selectRaw('g.product_id, SUM(l.remaining_quantity) as quantity')->groupBy('g.product_id')->pluck('quantity', 'product_id');
        $collectionCount = $r->user()->can('reports') ? app(Collections::class)->groups()->count() : 0;
        $needsOpening = ! DB::table('journal_entries')->exists();
        $setup = app(\App\Services\GettingStarted::class)->summary();
        $stockDay = $reports->stockDay($date);
        return view('warehouse.dashboard', compact('summary', 'recent', 'stock', 'aging', 'drafts', 'draftCounts', 'unverified', 'chart', 'products', 'productStocks', 'collectionCount', 'needsOpening', 'setup', 'stockDay'));
    }

    public function collections(Request $r, Collections $collections)
    {
        Gate::authorize('reports');
        $r->validate(['direction' => 'nullable|in:customer,farmer', 'q' => 'nullable|string|max:100']);
        $direction = $r->input('direction', 'customer');
        $groups = $collections->groups($direction, $r->input('q', ''));
        return view('warehouse.collections', compact('groups', 'direction', 'collections'));
    }

    public function index(Request $r, Reports $reports, string $type)
    {
        Gate::authorize('transact', $type);
        $f = $reports->filters($r->query() + ['type' => $type]);
        $f['type'] = $type;
        $documents = $reports->documents($f)->paginate(20)->withQueryString();

        return view('warehouse.transactions', compact('type', 'f', 'documents'));
    }

    public function create(string $type)
    {
        Gate::authorize('transact', $type);
        if ($type === 'farm_close') return redirect()->route('master.index', 'farms');

        return view('warehouse.form', ['type' => $type, 'document' => null]);
    }

    public function show(Document $document, Ledger $ledger)
    {
        Gate::authorize('view', $document);
        $document->load('party', 'relatedParty', 'items.grade.product', 'items.farmerCrop', 'weighings', 'reference');
        $outstanding = $ledger->outstanding($document);
        $journals = DB::table('journal_lines as l')->join('journal_entries as j', 'j.id', '=', 'l.journal_entry_id')->join('ledger_accounts as a', 'a.code', '=', 'l.account_code')->where('j.document_id', $document->id)->select('l.*', 'a.name')->get();
        $allocations = DB::table('payment_allocations as a')->join('documents as d', 'd.id', '=', 'a.payment_id')->where('invoice_id', $document->id)->select('d.id', 'd.number', 'd.operational_date', 'a.amount')->get();

        $category = $document->category_id ? DB::table('categories')->where('id', $document->category_id)->value('name') : null;
        $farmName = app(\App\Services\FarmCosts::class)->farmName($document->crop_cycle_id);
        $settledInvoices = DB::table('payment_allocations as a')->join('documents as d', 'd.id', '=', 'a.invoice_id')->where('a.payment_id', $document->id)->select('d.id', 'd.number', 'a.amount')->get();
        return view('warehouse.detail', compact('document', 'outstanding', 'journals', 'allocations', 'category', 'settledInvoices', 'farmName'));
    }

    public function edit(Document $document)
    {
        Gate::authorize('update', $document);
        abort_if($document->type === 'farm_close', 404);
        abort_unless(in_array($document->status, ['draft', 'waiting'], true), 409);

        return view('warehouse.form', ['type' => $document->type, 'document' => $document]);
    }

    public function inventory(Request $r, Reports $reports)
    {
        $f = $reports->filters($r->query() + ['from' => today()->toDateString(), 'to' => today()->toDateString()]);
        $stockDay = $reports->stockDay($f['to'], $f['product_grade_id'], $f['party_id'], $f);
        $lots = $reports->stock($f['to'], $f['product_grade_id'], $f['party_id'], $f)->paginate(20)->withQueryString();
        $movements = DB::table('inventory_movements as m')
            ->join('documents as d', 'd.id', '=', 'm.document_id')
            ->join('inventory_lots as lot', 'lot.id', '=', 'm.inventory_lot_id')
            ->join('document_items as origin_item', 'origin_item.id', '=', 'lot.document_item_id')
            ->join('documents as origin', 'origin.id', '=', 'origin_item.document_id')
            ->leftJoin('parties as supplier', 'supplier.id', '=', 'origin.party_id')
            ->leftJoin('parties as counterparty', 'counterparty.id', '=', 'd.party_id')
            ->join('product_grades as g', 'g.id', '=', 'lot.product_grade_id')
            ->join('products as p', 'p.id', '=', 'g.product_id')
            ->whereBetween('d.operational_date', [$f['from'], $f['to']])
            ->when($f['product_grade_id'], fn ($q) => $q->where('g.id', $f['product_grade_id']))
            ->when($f['party_id'], fn ($q) => $q->where(fn ($q) => $q->where('origin.party_id', $f['party_id'])->orWhere('d.party_id', $f['party_id'])))
            ->when($f['type'], fn ($q) => $q->where('d.type', $f['type']))
            ->when($f['q'], fn ($q) => $q->where(fn ($q) => $q->where('p.name', 'like', '%'.$f['q'].'%')
                ->orWhere('d.number', 'like', '%'.$f['q'].'%')->orWhere('origin.number', 'like', '%'.$f['q'].'%')
                ->orWhere('supplier.name', 'like', '%'.$f['q'].'%')->orWhere('counterparty.name', 'like', '%'.$f['q'].'%')))
            ->select('m.*', 'd.number', 'd.type', 'd.operational_date', 'p.name as product', 'g.name as grade')
            ->orderBy(match ($f['sort']) { 'number' => 'd.number', 'total' => 'm.cost', default => 'd.operational_date' }, $f['direction'])
            ->orderBy('m.id', $f['direction'])->paginate(25, ['*'], 'movements')->withQueryString();

        return view('warehouse.inventory', compact('f', 'lots', 'movements', 'stockDay'));
    }

    public function closings()
    {
        Gate::authorize('reports');

        return view('warehouse.closings', ['closings' => DailyClosing::where('status', '!=', 'open')->latest('operational_date')->paginate(20)]);
    }

    public function close(Request $r, Closing $closing)
    {
        Gate::authorize('manage');
        $data = $r->validate(['date' => 'required|date_format:Y-m-d|before_or_equal:today']);
        $closing->close($data['date'], true, $r->user());

        return redirect()->route('reports', ['mode' => 'financial', 'period' => 'day', 'day' => $data['date']])
            ->with('success', 'Buku tanggal '.\Carbon\Carbon::parse($data['date'])->format('d/m/Y').' sudah ditutup. Ini laporan hari tersebut. Cocokkan uang gudang melalui Tutup buku.');
    }

    public function verify(Request $r, DailyClosing $closing, Closing $service)
    {
        Gate::authorize('manage');
        $r->validate(['actual' => 'required|array']);
        $service->verify($closing, $r->user(), $r->input('actual'));

        return back()->with('success', 'Hasil pemeriksaan kas telah disimpan.');
    }

    public function print(Request $r, Document $document)
    {
        Gate::authorize('view', $document);
        $r->validate(['width' => 'nullable|in:58,80,A4']);

        return view('print.receipt', ['document' => $document->load('party', 'relatedParty', 'items.grade.product', 'weighings'), 'width' => $r->input('width', DB::table('settings')->where('key', 'paper_width')->value('value')), 'settings' => DB::table('settings')->pluck('value', 'key'),
            'farmName' => app(\App\Services\FarmCosts::class)->farmName($document->crop_cycle_id),
            'categoryName' => $document->category_id ? DB::table('categories')->where('id', $document->category_id)->value('name') : null]);
    }

    public function cancel(Request $r, Document $document)
    {
        Gate::authorize('update', $document);
        $data = $r->validate(['reason' => 'required|string|min:5|max:500']);
        DB::transaction(function () use ($r, $document, $data) {
            DB::table('business_locks')->where('id', 1)->lockForUpdate()->first();
            $document->refresh();
            app(Warehouse::class)->require(in_array($document->status,['draft', 'waiting'],true), 'Hanya draft yang dapat dibatalkan langsung. Gunakan koreksi untuk transaksi final.');
            $before = $document->toArray();
            $document->update(['status' => 'cancelled']);
            app(Warehouse::class)->audit($r->user()->id,'document.cancel','document',$document->id,$before,$document->toArray(),$data['reason']);
        });

        return back()->with('success','Draft dibatalkan; tidak ada saldo atau stok yang diubah.');
    }
}
