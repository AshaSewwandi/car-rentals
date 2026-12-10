<?php

namespace App\Http\Controllers\BusinessFinance;

use App\Http\Controllers\Controller;
use App\Models\BusinessFinance\ReserveFund;
use App\Models\BusinessFinance\ReserveMovement;
use App\Models\BusinessFinance\VehiclePlan;
use App\Services\BusinessFinance\DashboardService;
use App\Models\VehicleMaintenance;
use App\Services\BusinessFinance\BusinessVehicles;
use App\Services\BusinessFinance\Period;
use App\Services\BusinessFinance\ReserveBalanceService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ReserveController extends Controller
{
    public function index(Request $request, ReserveBalanceService $reserves, BusinessVehicles $businessVehicles, DashboardService $dashboard)
    {
        $full = $request->query('view') === 'full';
        $request->merge(['month' => $request->input('month', '')]);
        $period = $full ? Period::fromRequest($request) : new Period(now()->year);
        $summary = $reserves->summary($period);

        $movements = ReserveMovement::query()
            ->with(['fund', 'vehicle', 'maintenance', 'creator'])
            ->when($full, fn ($q) => $q->whereBetween('date', [$period->start()->toDateString(), $period->end()->toDateString()]))
            ->when(!$full, fn ($q) => $q->limit(15))
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->get();

        $linkablePayments = VehicleMaintenance::query()
            ->whereIn('vehicle_id', $businessVehicles->ids() ?: [0])
            ->orderByDesc('service_date')
            ->limit(100)
            ->get();

        $data = [
            'period' => $period,
            'summary' => $summary,
            'movements' => $movements,
            'vehicles' => $businessVehicles->all(),
            'linkablePayments' => $linkablePayments,
        ];

        if ($full) {
            return view('business-finance.reserves.full', $data);
        }

        return view('business-finance.reserves.simple', $data + [
            'goals' => $this->goals($summary, $dashboard),
            'businessCash' => $dashboard->businessCash(),
        ]);
    }

    /**
     * Plain-language goal for each fund: what it is for, how much it should
     * hold, and roughly how much to put in each month.
     */
    private function goals($summary, DashboardService $dashboard): array
    {
        $upcoming = $dashboard->upcomingPayments(12);
        $emergency = $dashboard->emergencyBuffer();
        $plan = VehiclePlan::query()->where('status', '!=', 'purchased')->orderBy('id')->first();

        $goals = [];
        foreach ($summary as $line) {
            $key = $line['fund']->key;
            $bills = $upcoming->where('fund', $key)->values();

            $goals[$key] = match ($key) {
                'emergency' => [
                    'goal' => $emergency['target'],
                    'per_month' => $emergency['per_month'],
                    'next' => null,
                    'goal_note' => $emergency['is_set'] ? 'Your chosen minimum' : 'Suggested from your repair history',
                ],
                'growth' => [
                    'goal' => $plan ? (float) $plan->down_payment : null,
                    'per_month' => $line['fund']->monthly_target !== null ? (float) $line['fund']->monthly_target : null,
                    'next' => null,
                    'goal_note' => $plan ? 'Down payment for ' . $plan->name : null,
                ],
                default => [
                    'goal' => $bills->isNotEmpty() ? (float) $bills->sum('amount') : null,
                    'per_month' => $bills->isNotEmpty() ? (float) $bills->where('overdue', false)->sum('per_month') + (float) $bills->where('overdue', true)->sum('to_hold') : null,
                    'next' => $bills->first(),
                    'goal_note' => $bills->isNotEmpty() ? 'Bills in the next 12 months' : null,
                ],
            };
        }

        return $goals;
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
            return back()->with('error', 'This withdrawal belongs to an owner withdrawal. Delete it from the Personal Money page.');
        }
        if (\App\Models\BusinessFinance\OwnerRepayment::query()->where('reserve_movement_id', $movement->id)->exists()) {
            return back()->with('error', 'This entry is money the owner put back. Delete it from the Personal Money page.');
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
