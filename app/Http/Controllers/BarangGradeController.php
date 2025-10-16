<?php

namespace App\Http\Controllers;

use App\Models\BarangGrade;
use Illuminate\Http\Request;

class BarangGradeController extends Controller
{
    /**
     * Index dengan filter tanggal (opsional).
     * - ?tanggal=YYYY-MM-DD -> hanya tanggal tsb
     * - tanpa query -> semua tanggal, dikelompokkan per tanggal (desc)
     */
    public function index(Request $request)
    {
        $selectedDate = $request->query('tanggal'); // string|null (YYYY-MM-DD)
        $allDates     = BarangGrade::selectRaw('DATE(tanggal) as tgl')
                            ->distinct()
                            ->orderByDesc('tgl')
                            ->pluck('tgl');         // Collection tanggal unik untuk dropdown

        if ($selectedDate) {
            $gradesByDate = collect([
                $selectedDate => BarangGrade::whereDate('tanggal', $selectedDate)
                    ->orderBy('nama_barang')
                    ->orderBy('grade')
                    ->get()
            ]);
        } else {
            $gradesByDate = BarangGrade::orderByDesc('tanggal')
                ->get()
                ->groupBy(fn($row) => \Carbon\Carbon::parse($row->tanggal)->toDateString());
        }

        return view('grade.index', [
            'gradesByDate' => $gradesByDate,
            'allDates'     => $allDates,
            'selectedDate' => $selectedDate,
            'today'        => now()->toDateString(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'nama_barang'   => 'required|string|max:100',
            'grade'         => 'required|string|max:10',
            'harga_perkilo' => 'required|numeric|min:0',
            'tanggal'       => 'required|date',
        ]);

        BarangGrade::create($data);

        return back()->with('success', 'Harga grade berhasil ditambahkan.');
    }

    public function update(Request $request, BarangGrade $grade)
    {
        $data = $request->validate([
            'nama_barang'   => 'required|string|max:100',
            'grade'         => 'required|string|max:10',
            'harga_perkilo' => 'required|numeric|min:0',
            'tanggal'       => 'required|date',
        ]);

        $grade->update($data);

        return back()->with('success', 'Harga grade berhasil diperbarui.');
    }

    public function destroy(BarangGrade $grade)
    {
        $grade->delete();
        return back()->with('success', 'Harga grade dihapus.');
    }
}
