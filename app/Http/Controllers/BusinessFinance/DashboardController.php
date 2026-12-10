<?php

namespace App\Http\Controllers\BusinessFinance;

use App\Http\Controllers\Controller;
use App\Services\BusinessFinance\BusinessVehicles;
use App\Services\BusinessFinance\DashboardService;
use App\Services\BusinessFinance\Period;
use App\Services\BusinessFinance\ProfitLossService;
use App\Services\BusinessFinance\ReserveBalanceService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DashboardController extends Controller
{
    public function index(
        Request $request,
        BusinessVehicles $businessVehicles,
        ProfitLossService $profitLoss,
        ReserveBalanceService $reserves,
        DashboardService $dashboard,
    ) {
        $period = Period::fromRequest($request);
        $allVehicles = $businessVehicles->all();

        $filters = $request->validate([
            'vehicle' => ['nullable', Rule::in($allVehicles->pluck('id')->map(fn ($id) => (string) $id)->all())],
            'category' => ['nullable', Rule::in(array_keys(config('business_finance.expense_categories')))],
        ]);

        $selectedVehicle = $businessVehicles->find($filters['vehicle'] ?? null);
        $vehicles = $selectedVehicle ? collect([$selectedVehicle]) : $allVehicles;
        $category = $filters['category'] ?? null;

        $pl = $profitLoss->build($vehicles, $period, $category);

        // Charts always show the whole year so trends are visible, even when one month is selected.
        $yearPl = $period->month ? $profitLoss->build($vehicles, new Period($period->year)) : $pl;

        $reserveSummary = $reserves->summary($period);

        // Simple view by default; ?view=full shows every detail.
        $template = $request->query('view') === 'full' ? 'business-finance.dashboard' : 'business-finance.simple';

        return view($template, [
            'period' => $period,
            'allVehicles' => $allVehicles,
            'vehicles' => $vehicles,
            'selectedVehicle' => $selectedVehicle,
            'category' => $category,
            'categories' => config('business_finance.expense_categories'),
            'pl' => $pl,
            'yearPl' => $yearPl,
            'reserveSummary' => $reserveSummary,
            'alerts' => $dashboard->alerts($reserveSummary),
            'forecast' => $dashboard->renewalForecast(),
            'upcoming' => $dashboard->upcomingPayments(12),
            'emergency' => $dashboard->emergencyBuffer(),
            'businessCash' => $dashboard->businessCash(),
            'missingPlates' => $businessVehicles->missingPlates(),
            // Owner withdrawals are business-level, so only shown for all vehicles.
            'drawingsTotal' => $selectedVehicle ? null : $profitLoss->netOwnerDrawings($period),
        ]);
    }
}
