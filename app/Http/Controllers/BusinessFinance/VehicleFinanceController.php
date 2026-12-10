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
    public function show(Request $request, int $vehicle, BusinessVehicles $businessVehicles, ProfitLossService $profitLoss, \App\Services\BusinessFinance\DashboardService $dashboard)
    {
        // 404 for anything that is not a business vehicle (e.g. the personal Aqua).
        $model = $businessVehicles->find($vehicle) ?? abort(404);

        // Simple view by default (opens on this month); ?view=full shows every figure (opens on the year).
        $full = $request->query('view') === 'full';
        if ($full) {
            $request->merge(['month' => $request->input('month', '')]);
        }
        $period = Period::fromRequest($request);
        $pl = $profitLoss->build(collect([$model]), $period);

        if (!$full) {
            return view('business-finance.vehicles.simple', [
                'vehicle' => $model,
                'period' => $period,
                'pl' => $pl,
                'r' => $pl['vehicles'][$model->id]['total'] ?? $pl['total'],
                'service' => $dashboard->services()->forVehicle($model),
                'renewals' => $dashboard->renewalForecast()->filter(fn ($f) => $f['vehicle']->id === $model->id)->values(),
                'categories' => config('business_finance.expense_categories'),
                'allVehicles' => $businessVehicles->all(),
            ]);
        }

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
