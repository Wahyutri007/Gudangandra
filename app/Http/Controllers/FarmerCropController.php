<?php

namespace App\Http\Controllers;

use App\Models\FarmerCrop;
use App\Models\Party;
use App\Models\Product;
use App\Services\FarmerCrops;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class FarmerCropController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('reports');
        $filters = $request->validate(['party' => 'nullable|integer|exists:parties,id', 'product' => 'nullable|integer|exists:products,id']);
        $receipts = DB::table('document_items as i')->join('documents as d', 'd.id', '=', 'i.document_id')
            ->join('product_grades as g', 'g.id', '=', 'i.product_grade_id')
            ->join('products as p', 'p.id', '=', 'g.product_id')->leftJoin('parties as supplier', 'supplier.id', '=', 'd.party_id')
            ->where('d.status', 'final')->whereNotNull('d.finalized_at')->where('d.operational_date', '<=', today()->toDateString())
            ->whereIn('d.type', ['purchase', 'harvest'])
            ->when($filters['party'] ?? null, fn ($q, $id) => $q->where('d.party_id', $id))
            ->when($filters['product'] ?? null, fn ($q, $id) => $q->where('p.id', $id))
            ->select('d.party_id', 'd.type', 'supplier.name as farmer', 'p.id as product_id', 'p.name as product')
            ->selectRaw("SUM(i.quantity) as quantity, SUM(CASE WHEN i.disposition = 'saleable' THEN i.quantity ELSE 0 END) as saleable_kg, COUNT(DISTINCT d.id) as receipt_count, MAX(d.operational_date) as last_received_on")
            ->groupBy('d.party_id', 'd.type', 'supplier.name', 'p.id', 'p.name')
            ->orderByDesc('last_received_on')->orderBy('p.name')->paginate(20)->withQueryString();
        $farmers = Party::where('type', 'farmer')->orderBy('name')->get(['id', 'name']);
        $products = Product::orderBy('name')->get(['id', 'name']);
        $totals = app(FarmerCrops::class)->received(through: today()->toDateString())->whereNotNull('i.farmer_crop_id')
            ->selectRaw('i.farmer_crop_id, SUM(i.quantity) as quantity, SUM(i.total) as value, MAX(d.operational_date) as last_received_on')
            ->groupBy('i.farmer_crop_id');
        $harvests = FarmerCrop::with('party', 'product')->joinSub($totals, 'totals', 'totals.farmer_crop_id', '=', 'farmer_crops.id')
            ->when($filters['party'] ?? null, fn ($q, $id) => $q->where('party_id', $id))
            ->when($filters['product'] ?? null, fn ($q, $id) => $q->where('product_id', $id))
            ->select('farmer_crops.*', 'totals.quantity', 'totals.value', 'totals.last_received_on')
            ->orderByRaw("CASE WHEN status IN ('planned','growing','harvesting') THEN 0 ELSE 1 END")
            ->orderByDesc('farmer_crops.id')->paginate(20, ['*'], 'harvest_page')->withQueryString();

        return view('warehouse.crops.index', compact('receipts', 'harvests', 'filters', 'farmers', 'products'));
    }

    public function create(Request $request)
    {
        Gate::authorize('manage');
        $filters = $request->validate(['party' => 'nullable|integer|exists:parties,id', 'product' => 'nullable|integer|exists:products,id']);

        return redirect()->route('transactions.create', ['type' => 'purchase'] + array_filter($filters));
    }

    public function edit(FarmerCrop $crop)
    {
        Gate::authorize('manage');

        return redirect()->route('crops.show', $crop);
    }

    public function store()
    {
        Gate::authorize('manage');
        abort(410, 'Form musim tanam sudah tidak digunakan. Catat hasil melalui barang masuk.');
    }

    public function update(FarmerCrop $crop)
    {
        Gate::authorize('manage');
        abort(410, 'Arsip lama disimpan untuk riwayat. Catat hasil baru melalui barang masuk.');
    }

    public function show(FarmerCrop $crop, FarmerCrops $service)
    {
        Gate::authorize('reports');
        $crop->load('party', 'product');
        $summary = $service->summary($crop);

        return view('warehouse.crops.show', compact('crop', 'summary'));
    }

    public function finish(Request $request, FarmerCrop $crop, FarmerCrops $service)
    {
        $service->finish($request->user(), $crop, $request->all());

        return redirect()->route('crops.show', $crop)->with('success', 'Rangkaian panen selesai. Barang masuk berikutnya memulai rangkaian baru.');
    }
}
