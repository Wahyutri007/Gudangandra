<?php

namespace App\Http\Controllers;

use App\Services\FarmDashboard;
use App\Services\Reports;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class FarmDashboardController extends Controller
{
    public function __invoke(Request $request, Reports $reports, FarmDashboard $dashboard)
    {
        Gate::authorize('reports');
        $filters = $reports->filters($request->query());
        $data = $dashboard->data($filters);

        return view('warehouse.farm-dashboard', $data + [
            'filters' => $filters, 'farms' => DB::table('farms')->orderBy('name')->get(),
            'periods' => app(\App\Services\FarmPeriods::class)->history($filters['farm_id'] ?? null),
            'harvests' => $dashboard->harvests($filters)->paginate(15, ['*'], 'harvest_page')->withQueryString(),
            'expenses' => $dashboard->expenses($filters)->paginate(15, ['*'], 'expense_page')->withQueryString(),
        ]);
    }
}
