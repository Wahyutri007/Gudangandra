<?php

namespace App\Livewire;

use App\Models\ForecastRun;
use App\Models\ProductGrade;
use App\Services\FarmerCrops;
use App\Services\Forecasts;
use App\Services\Reports;
use App\Support\Decimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Url;
use Livewire\Component;

class ForecastDashboard extends Component
{
    #[Url]
    public int $horizon = 30;

    #[Url]
    public string $side = 'sell';

    #[Url]
    public string $grade = '';

    public function refreshForecast(): void
    {
        Gate::authorize('reports');
        app(Forecasts::class)->refresh(true);
        session()->flash('success', 'Prediksi diperbarui dari transaksi dan catatan terbaru.');
    }

    public function render()
    {
        Gate::authorize('reports');
        $this->validate([
            'horizon' => ['required', 'integer', Rule::in(config('forecasting.horizons'))],
            'side' => 'required|in:buy,sell', 'grade' => 'nullable|integer|exists:product_grades,id',
        ]);
        $run = ForecastRun::where('status', 'completed')->latest('id')->first();
        $latestRun = ForecastRun::latest('id')->first();
        $rows = collect();
        if ($run) {
            $rows = DB::table('price_forecasts as f')->join('product_grades as g', 'g.id', '=', 'f.product_grade_id')->join('products as p', 'p.id', '=', 'g.product_id')
                ->where('f.forecast_run_id', $run->id)->where('f.side', $this->side)->where('f.horizon_days', $this->horizon)
                ->when($this->grade !== '', fn ($q) => $q->where('g.id', $this->grade))
                ->select('f.*', 'p.name as product', 'g.name as grade_name', 'p.id as product_id')
                ->orderByDesc('f.change_pct')->get()->map(function ($row) {
                    $row->details = json_decode($row->details, true);

                    return $row;
                });
        }
        $product = $this->grade ? ProductGrade::find($this->grade)?->product_id : null;
        $date = today()->toDateString();
        $flows = app(Forecasts::class)->flows($date);
        $progress = app(FarmerCrops::class)->progress($date);
        $stock = app(Reports::class)->stockDay($date)['rows']->groupBy('product_id')
            ->map(fn ($items) => Decimal::sum($items->pluck('remaining_quantity'), 3));
        $activity = collect(array_unique([...array_keys($flows), ...$stock->keys()->all(), ...array_keys($progress)]))
            ->when($product, fn ($c) => $c->filter(fn ($id) => (int) $id === (int) $product))
            ->map(fn ($id) => ($flows[$id] ?? []) + ['product_id' => $id, 'stock_kg' => $stock->get($id, '0'), 'harvest' => $progress[$id] ?? []]);
        $productNames = DB::table('products')->pluck('name', 'id');
        $grades = ProductGrade::with('product')->where('active', true)->whereHas('product', fn ($q) => $q->where('active', true))->get();

        return view('livewire.forecast-dashboard', compact('run', 'latestRun', 'rows', 'activity', 'productNames', 'grades'));
    }
}
