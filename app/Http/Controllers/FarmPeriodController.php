<?php

namespace App\Http\Controllers;

use App\Services\FarmPeriods;
use App\Support\Decimal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class FarmPeriodController extends Controller
{
    public function create(int $farm, FarmPeriods $periods)
    {
        Gate::authorize('manage');
        $record = DB::table('farms')->where('active', true)->find($farm);
        abort_unless($record, 404);
        abort_if($periods->current($farm), 422, 'Selesaikan panen periode berjalan sebelum mulai tanam baru.');

        return view('warehouse.farm-period-form', ['farm' => $record, 'products' => DB::table('products')->where('active', true)->orderBy('name')->get()]);
    }

    public function finish(int $farm, int $period, FarmPeriods $periods)
    {
        Gate::authorize('manage');
        $record = DB::table('farm_periods')->where('farm_id', $farm)->find($period);
        abort_unless($record, 404);
        if ($record->ended_on) {
            return redirect()->route('farms.dashboard', ['farm_period_id' => $period]);
        }

        return view('warehouse.farm-period-close', ['farm' => DB::table('farms')->find($farm), 'period' => $record,
            'amount' => Decimal::sum($periods->balances($period)->pluck('balance'))]);
    }

    public function start(Request $request, int $farm, FarmPeriods $periods)
    {
        Gate::authorize('manage');
        $data = $request->validate(['started_on' => 'required|date_format:Y-m-d', 'product_ids' => 'required|array|min:1', 'product_ids.*' => 'required|integer|distinct']);
        $periods->start($request->user(), $farm, $data['started_on'], $data['product_ids']);

        return redirect()->route('master.index', ['farms', 'q' => $request->input('farm_name')])->with('success', 'Tanam baru dimulai. Biaya dan nomor panen memakai periode baru.');
    }

    public function close(Request $request, int $farm, int $period, FarmPeriods $periods)
    {
        Gate::authorize('manage');
        $data = $request->validate(['ended_on' => 'required|date_format:Y-m-d', 'expected_wip' => ['required', 'regex:/^\d{1,16}(?:\.\d{1,2})?$/D']]);
        $periods->close($request->user(), $farm, $period, $data['ended_on'], $data['expected_wip']);

        return redirect()->route('master.index', 'farms')->with('success', 'Panen ditutup. Riwayat periode dan laporannya tetap tersimpan.');
    }
}
