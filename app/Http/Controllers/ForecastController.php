<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Gate;

class ForecastController extends Controller
{
    public function index()
    {
        Gate::authorize('reports');

        return view('warehouse.forecasts.index');
    }

    public function simulationDownload()
    {
        abort_unless(config('warehouse.simulation'), 404);
        Gate::authorize('reports');
        $path = storage_path('app/private/simulation/simulasi-payakumbuh.zip');
        abort_unless(is_file($path), 404);

        return response()->download($path, 'SIMULASI-payakumbuh.zip');
    }

    public function inputs()
    {
        Gate::authorize('manage');

        return redirect()->route('forecasts');
    }

    public function market()
    {
        $this->retiredInput();
    }

    public function factor()
    {
        $this->retiredInput();
    }

    public function mapping()
    {
        $this->retiredInput();
    }

    public function weatherLocation()
    {
        $this->retiredInput();
    }

    public function deleteFactor(int $id)
    {
        $this->retiredInput();
    }

    private function retiredInput(): never
    {
        Gate::authorize('manage');
        abort(410, 'Prediksi otomatis memakai catatan gudang. Isian acuan tambahan sudah tidak digunakan.');
    }
}
