<?php

namespace App\Http\Controllers\BusinessFinance;

use App\Http\Controllers\Controller;
use App\Models\BusinessFinance\FinancePayment;
use App\Models\BusinessFinance\VehiclePlan;
use App\Services\BusinessFinance\BusinessVehicles;
use App\Services\BusinessFinance\GrowthPlanner;
use Illuminate\Http\Request;

class GrowthController extends Controller
{
    public function index(\Illuminate\Http\Request $request, GrowthPlanner $planner, BusinessVehicles $businessVehicles)
    {
        // Simple view by default; ?view=full shows every figure and all plan actions.
        $template = $request->query('view') === 'full' ? 'business-finance.growth.index' : 'business-finance.growth.simple';

        $analysis = $planner->analysis();
        $growth = $planner->growthFund();
        $plans = $planner->plans();

        return view($template, [
            'allVehicles' => $businessVehicles->all(),
            'analysis' => $analysis,
            'growth' => $growth,
            'plans' => $plans,
            'evaluations' => $plans->mapWithKeys(fn ($p) => [$p->id => $planner->evaluate($p, $analysis, $growth)]),
            'candidates' => $businessVehicles->candidates(),
        ]);
    }

    public function storePlan(Request $request)
    {
        VehiclePlan::create($this->validatePlan($request) + ['created_by' => $request->user()?->id]);

        return back()->with('success', 'Vehicle plan saved.');
    }

    public function updatePlan(Request $request, VehiclePlan $plan)
    {
        $data = $this->validatePlan($request);
        if ($request->filled('status') && $plan->status !== 'purchased') {
            $data['status'] = $request->validate(['status' => ['in:planning,cancelled']])['status'];
        }
        $plan->update($data);

        return back()->with('success', 'Vehicle plan updated.');
    }

    public function destroyPlan(VehiclePlan $plan)
    {
        if ($plan->status === 'purchased') {
            return back()->with('error', 'A purchased plan has finance records and cannot be deleted.');
        }
        $plan->delete();

        return back()->with('success', 'Vehicle plan deleted.');
    }

    public function markPurchased(Request $request, VehiclePlan $plan, GrowthPlanner $planner)
    {
        if ($plan->status === 'purchased') {
            return back()->with('error', 'This plan is already marked as purchased.');
        }

        $data = $request->validate([
            'vehicle_id' => ['required', 'exists:vehicles,id'],
            'purchase_date' => ['required', 'date'],
            'finance_start_date' => ['required', 'date'],
            'insurance_renewal_month' => ['required', 'integer', 'between:1,12'],
            'licence_renewal_month' => ['required', 'integer', 'between:1,12'],
            'take_from_growth_fund' => ['nullable', 'boolean'],
        ]);

        $planner->markPurchased($plan, $data, $request->user()?->id);

        return back()->with('success', "{$plan->name} marked as purchased. The vehicle is now part of Business Finance.");
    }

    public function storeInstallment(Request $request, VehiclePlan $plan, GrowthPlanner $planner)
    {
        $data = $request->validate([
            'date' => ['required', 'date'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:99999999'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $planner->recordInstallment($plan, $data, $request->user()?->id);

        return back()->with('success', 'Installment recorded.');
    }

    public function destroyInstallment(FinancePayment $payment)
    {
        $payment->delete();

        return back()->with('success', 'Installment deleted.');
    }

    private function validatePlan(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'vehicle_price' => ['required', 'numeric', 'min:1', 'max:999999999'],
            'down_payment' => ['required', 'numeric', 'min:0', 'lte:vehicle_price'],
            'monthly_installment' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'installment_months' => ['required', 'integer', 'min:1', 'max:120'],
            'expected_monthly_rent' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'expected_monthly_running_cost' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'insurance_premium' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'licence_annual_cost' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [
            'down_payment.lte' => 'The down payment cannot be more than the vehicle price.',
        ]);
    }
}
