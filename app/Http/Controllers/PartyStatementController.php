<?php

namespace App\Http\Controllers;

use App\Models\Party;
use App\Services\PartyStatement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class PartyStatementController extends Controller
{
    public function show(Request $request, Party $party, PartyStatement $statements)
    {
        Gate::authorize('reports');
        abort_unless(in_array($party->type, ['farmer', 'customer'], true), 404);
        $period = validator($request->query() + ['from' => today()->startOfMonth()->toDateString(), 'to' => today()->toDateString()], [
            'from' => 'required|date_format:Y-m-d|before_or_equal:today',
            'to' => 'required|date_format:Y-m-d|after_or_equal:from|before_or_equal:today',
        ])->validate();
        $statement = $statements->build($party, $period['from'], $period['to']);

        return view('warehouse.whatsapp', compact('party', 'period', 'statement'));
    }
}
