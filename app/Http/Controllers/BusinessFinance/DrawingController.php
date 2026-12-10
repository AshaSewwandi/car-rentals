<?php

namespace App\Http\Controllers\BusinessFinance;

use App\Http\Controllers\Controller;
use App\Models\BusinessFinance\OwnerDrawing;
use App\Services\BusinessFinance\BusinessVehicles;
use App\Services\BusinessFinance\GrowthPlanner;
use App\Services\BusinessFinance\Period;
use App\Services\BusinessFinance\ProfitLossService;
use App\Services\BusinessFinance\ReserveBalanceService;
use Illuminate\Http\Request;

class DrawingController extends Controller
{
    public function index(Request $request, ProfitLossService $profitLoss, ReserveBalanceService $reserves, BusinessVehicles $businessVehicles)
    {
        $request->merge(['month' => $request->input('month', '')]);
        $period = Period::fromRequest($request);
        $drawings = $profitLoss->ownerDrawings($period);
        $pl = $profitLoss->build($businessVehicles->all(), $period);

        return view('business-finance.drawings.index', [
            'period' => $period,
            'drawings' => $drawings,
            'cashGain' => $pl['total']['cash_net'],
            'funds' => $reserves->funds(),
            'allVehicles' => $businessVehicles->all(),
        ]);
    }

    public function store(Request $request, GrowthPlanner $planner)
    {
        $data = $request->validate([
            'date' => ['required', 'date'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:99999999'],
            'source' => ['required', 'in:cash,reserve'],
            'reserve_fund_id' => ['required_if:source,reserve', 'nullable', 'exists:bf_reserve_funds,id'],
            'purpose' => ['required', 'string', 'max:150'],
            'note' => ['nullable', 'string', 'max:255'],
        ], [
            'reserve_fund_id.required_if' => 'Choose which reserve fund the money comes from.',
        ]);

        $planner->recordDrawing($data, $request->user()?->id);

        return back()->with('success', 'Owner withdrawal recorded.');
    }

    public function destroy(OwnerDrawing $drawing, GrowthPlanner $planner)
    {
        $planner->deleteDrawing($drawing);

        return back()->with('success', 'Owner withdrawal deleted.');
    }
}
