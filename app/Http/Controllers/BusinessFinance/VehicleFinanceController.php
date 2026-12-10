<?php

namespace App\Http\Controllers\BusinessFinance;

use App\Http\Controllers\Controller;
use App\Models\BusinessFinance\ReserveMovement;
use App\Services\BusinessFinance\BusinessVehicles;
use App\Services\BusinessFinance\Period;
use App\Services\BusinessFinance\ProfitLossService;
use Illuminate\Http\Request;

class VehicleFinanceController extends Controller
{
    public function show(Request $request, int $vehicle, BusinessVehicles $businessVehicles, ProfitLossService $profitLoss)
    {
        // 404 for anything that is not a business vehicle (e.g. the personal Aqua).
        $model = $businessVehicles->find($vehicle) ?? abort(404);

        $request->merge(['month' => $request->input('month', '')]);
        $period = Period::fromRequest($request);
        $pl = $profitLoss->build(collect([$model]), $period);

        $reserveMovements = ReserveMovement::query()
            ->with('fund')
            ->where('vehicle_id', $model->id)
            ->whereBetween('date', [$period->start()->toDateString(), $period->end()->toDateString()])
            ->orderByDesc('date')
            ->get();

        return view('business-finance.vehicles.show', [
            'vehicle' => $model,
            'period' => $period,
            'pl' => $pl,
            'rows' => $pl['vehicles'][$model->id] ?? ['months' => [], 'total' => []],
            'reserveMovements' => $reserveMovements,
            'categories' => config('business_finance.expense_categories'),
            'allVehicles' => $businessVehicles->all(),
        ]);
    }
}
