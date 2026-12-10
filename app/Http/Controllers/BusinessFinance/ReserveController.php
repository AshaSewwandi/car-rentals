<?php

namespace App\Http\Controllers\BusinessFinance;

use App\Http\Controllers\Controller;
use App\Models\BusinessFinance\ReserveFund;
use App\Models\BusinessFinance\ReserveMovement;
use App\Models\VehicleMaintenance;
use App\Services\BusinessFinance\BusinessVehicles;
use App\Services\BusinessFinance\Period;
use App\Services\BusinessFinance\ReserveBalanceService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ReserveController extends Controller
{
    public function index(Request $request, ReserveBalanceService $reserves, BusinessVehicles $businessVehicles)
    {
        $request->merge(['month' => $request->input('month', '')]);
        $period = Period::fromRequest($request);
        $summary = $reserves->summary($period);

        $movements = ReserveMovement::query()
            ->with(['fund', 'vehicle', 'maintenance', 'creator'])
            ->whereBetween('date', [$period->start()->toDateString(), $period->end()->toDateString()])
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->get();

        $linkablePayments = VehicleMaintenance::query()
            ->whereIn('vehicle_id', $businessVehicles->ids() ?: [0])
            ->orderByDesc('service_date')
            ->limit(100)
            ->get();

        return view('business-finance.reserves.index', [
            'period' => $period,
            'summary' => $summary,
            'movements' => $movements,
            'vehicles' => $businessVehicles->all(),
            'linkablePayments' => $linkablePayments,
        ]);
    }

    public function storeMovement(Request $request, ReserveBalanceService $reserves, BusinessVehicles $businessVehicles)
    {
        $ids = $businessVehicles->ids();
        $data = $request->validate([
            'reserve_fund_id' => ['required', 'exists:bf_reserve_funds,id'],
            'type' => ['required', Rule::in(['contribution', 'withdrawal', 'transfer'])],
            'to_fund_id' => ['required_if:type,transfer', 'nullable', 'exists:bf_reserve_funds,id', 'different:reserve_fund_id'],
            'date' => ['required', 'date'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:99999999'],
            'vehicle_id' => ['nullable', Rule::in($ids)],
            'vehicle_maintenance_id' => ['nullable', Rule::exists('vehicle_maintenances', 'id')->whereIn('vehicle_id', $ids ?: [0])],
            'note' => ['nullable', 'string', 'max:255'],
        ], [
            'to_fund_id.required_if' => 'Choose the fund to transfer to.',
            'to_fund_id.different' => 'A transfer needs two different funds.',
        ]);

        $reserves->record($data, $request->user()?->id);

        return back()->with('success', 'Reserve movement recorded.');
    }

    public function destroyMovement(ReserveMovement $movement, ReserveBalanceService $reserves)
    {
        if (\App\Models\BusinessFinance\OwnerDrawing::query()->where('reserve_movement_id', $movement->id)->exists()) {
            return back()->with('error', 'This withdrawal belongs to an owner withdrawal. Delete it from the Owner withdrawals page.');
        }

        $reserves->delete($movement);

        return back()->with('success', 'Reserve movement deleted.');
    }

    public function updateFund(Request $request, ReserveFund $fund)
    {
        $data = $request->validate([
            'opening_balance' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'opening_date' => ['nullable', 'date'],
            'monthly_target' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'low_balance_threshold' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
        ]);

        $fund->update($data);

        return back()->with('success', "{$fund->name} updated.");
    }
}
