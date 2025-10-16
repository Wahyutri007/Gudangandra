<?php

namespace App\Http\Controllers;

use App\Models\BarangMasuk;
use App\Models\BarangMasukDetail;
use App\Models\BarangGrade;
use App\Models\Supplier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BarangMasukController extends Controller
{
    public function index(Request $request)
    {
        $filterDate     = $request->query('tanggal');
        $filterSupplier = $request->query('supplier_id');

        $query = BarangMasuk::with(['supplier','details'])
            ->when($filterDate, fn($q) => $q->whereDate('tanggal_masuk', $filterDate))
            ->when($filterSupplier, fn($q) => $q->where('supplier_id', $filterSupplier))
            ->orderByDesc('tanggal_masuk');

        $data = $query->get();

        // Group: Supplier -> Tanggal (folder per tanggal)
        $grouped = $data->groupBy(fn($r) => optional($r->supplier)->nama_supplier ?? 'Tanpa Supplier')
            ->map(fn($rows) => $rows->groupBy(fn($r) => $r->tanggal_masuk));

        $hargaHariIni = BarangGrade::whereDate('tanggal', now())->orderBy('nama_barang')->orderBy('grade')->get();
        $suppliers    = Supplier::orderBy('nama_supplier')->get();

        return view('barang_masuk.index', [
            'barangMasuk'  => $grouped,
            'hargaHariIni' => $hargaHariIni,
            'filterDate'   => $filterDate,
            'filterSupplier' => $filterSupplier,
            'suppliers'    => $suppliers,
        ]);
    }

    public function create(Request $request)
    {
        $suppliers   = Supplier::orderBy('nama_supplier')->get();
        $defaultDate = $request->get('tanggal', now()->toDateString());
        $grades      = BarangGrade::whereDate('tanggal', $defaultDate)->orderBy('nama_barang')->orderBy('grade')->get();

        return view('barang_masuk.create_modal', compact('suppliers','grades','defaultDate'));
    }

   // app/Http/Controllers/BarangMasukController.php

public function getHargaByTanggal(Request $request)
{
    $request->validate(['tanggal' => 'required|date']);
    $grades = \App\Models\BarangGrade::whereDate('tanggal', $request->tanggal)
        ->orderBy('nama_barang')->orderBy('grade')
        ->get(['nama_barang','grade','harga_perkilo']);

    return response()->json($grades);
}
    public function store(Request $request)
    {
        $validated = $request->validate([
            'supplier_id'               => 'required|exists:suppliers,id',
            'tanggal_masuk'             => 'required|date',
            'items'                     => 'required|array|min:1',
            'items.*.nama_barang'       => 'required|string',
            'items.*.grade'             => 'required|string',
            'items.*.jumlah_kilo'       => 'required|numeric|min:0.01',
            'items.*.harga_perkilo'     => 'required|numeric|min:0',
        ]);

        $bm = DB::transaction(function () use ($validated) {
            $header = BarangMasuk::firstOrCreate(
                ['supplier_id' => $validated['supplier_id'], 'tanggal_masuk' => $validated['tanggal_masuk']],
                []
            );

            $rows = [];
            foreach ($validated['items'] as $it) {
                $rows[] = [
                    'barang_masuk_id' => $header->id,
                    'nama_barang'     => $it['nama_barang'],
                    'grade'           => $it['grade'],
                    'jumlah_kilo'     => $it['jumlah_kilo'],
                    'harga_perkilo'   => $it['harga_perkilo'],
                    'total_harga'     => $it['jumlah_kilo'] * $it['harga_perkilo'],
                    'created_at'      => now(),
                    'updated_at'      => now(),
                ];
            }
            BarangMasukDetail::insert($rows);

            return $header->fresh(['supplier','details']);
        });

        if ($request->expectsJson() || $request->ajax()) {
            $supplierName = optional($bm->supplier)->nama_supplier ?? 'Tanpa Supplier';
            $supplierSlug = Str::slug($supplierName);
            $dateKey      = $bm->tanggal_masuk;
            $blockHtml    = view('barang_masuk.partials.transaction_block', ['bm' => $bm])->render();
            $subtotal     = $bm->details->sum('total_harga');

            return response()->json([
                'ok'            => true,
                'message'       => 'Barang Masuk tersimpan.',
                'supplier_name' => $supplierName,
                'supplier_slug' => $supplierSlug,
                'date_key'      => $dateKey,
                'bm_id'         => $bm->id,
                'subtotal'      => $subtotal,
                'block_html'    => $blockHtml,
            ]);
        }

        return redirect()->route('barang_masuk.index')->with('success', 'Barang Masuk tersimpan.');
    }

    public function updateStatus(BarangMasuk $bm)
    {
        $bm->status = $bm->status === 'Lunas' ? 'Belum' : 'Lunas';
        $bm->save();
        return back();
    }
public function destroy(Request $request, BarangMasuk $bm)
{
    $id = $bm->id;
    $bm->delete();

    if ($request->ajax() || $request->expectsJson()) {
        return response()->json([
            'ok'      => true,
            'id'      => $id,
            'message' => 'Transaksi (file) dihapus.',
        ]);
    }

    return back()->with('success', 'Transaksi dihapus.');
}


    /* ==== ITEM MODALS ==== */
    public function createItem(BarangMasuk $bm)
    {
        $grades = BarangGrade::whereDate('tanggal', $bm->tanggal_masuk)->orderBy('nama_barang')->orderBy('grade')->get();
        return view('barang_masuk.items.create', compact('bm','grades'));
    }

    public function editItem(BarangMasukDetail $item)
    {
        $bm     = BarangMasuk::findOrFail($item->barang_masuk_id);
        $grades = BarangGrade::whereDate('tanggal', $bm->tanggal_masuk)->orderBy('nama_barang')->orderBy('grade')->get();
        return view('barang_masuk.items.edit', compact('bm','item','grades'));
    }

    public function deleteItemView(BarangMasukDetail $item)
    {
        $bm = BarangMasuk::findOrFail($item->barang_masuk_id);
        return view('barang_masuk.items.delete', compact('bm','item'));
    }

    /* ==== ITEM ACTIONS ==== */
    public function storeItem(Request $request, BarangMasuk $bm)
    {
        $data = $request->validate([
            'nama_barang'   => 'required|string',
            'grade'         => 'required|string',
            'jumlah_kilo'   => 'required|numeric|min:0.01',
            'harga_perkilo' => 'required|numeric|min:0',
        ]);

        $data['barang_masuk_id'] = $bm->id;
        $data['total_harga']     = $data['jumlah_kilo'] * $data['harga_perkilo'];
        $item = BarangMasukDetail::create($data);

        return response()->json([
            'ok' => true,
            'item' => [
                'id'            => $item->id,
                'nama_barang'   => $item->nama_barang,
                'grade'         => $item->grade,
                'jumlah_kilo'   => $item->jumlah_kilo,
                'harga_perkilo' => $item->harga_perkilo,
                'total_harga'   => $item->total_harga,
                'bm_id'         => $bm->id,
            ],
            'subtotal' => $bm->details()->sum('total_harga'),
            'message'  => 'Item ditambahkan.',
        ]);
    }

    public function updateItem(Request $request, BarangMasukDetail $item)
    {
        $data = $request->validate([
            'nama_barang'   => 'required|string',
            'grade'         => 'required|string',
            'jumlah_kilo'   => 'required|numeric|min:0.01',
            'harga_perkilo' => 'required|numeric|min:0',
        ]);
        $data['total_harga'] = $data['jumlah_kilo'] * $data['harga_perkilo'];
        $item->update($data);

        $bm = BarangMasuk::findOrFail($item->barang_masuk_id);

        return response()->json([
            'ok' => true,
            'item' => [
                'id'            => $item->id,
                'nama_barang'   => $item->nama_barang,
                'grade'         => $item->grade,
                'jumlah_kilo'   => $item->jumlah_kilo,
                'harga_perkilo' => $item->harga_perkilo,
                'total_harga'   => $item->total_harga,
                'bm_id'         => $bm->id,
            ],
            'subtotal' => $bm->details()->sum('total_harga'),
            'message'  => 'Item diupdate.',
        ]);
    }

    public function destroyItem(BarangMasukDetail $item)
    {
        $bmId = $item->barang_masuk_id;
        $item->delete();
        $subtotal = BarangMasuk::findOrFail($bmId)->details()->sum('total_harga');

        return response()->json([
            'ok'       => true,
            'bm_id'    => $bmId,
            'subtotal' => $subtotal,
            'message'  => 'Item dihapus.',
        ]);
    }
}
