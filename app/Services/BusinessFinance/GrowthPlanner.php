<?php

namespace App\Services\BusinessFinance;

use App\Models\BusinessFinance\FinancePayment;
use App\Models\BusinessFinance\OwnerDrawing;
use App\Models\BusinessFinance\ReserveMovement;
use App\Models\BusinessFinance\VehiclePlan;
use App\Models\BusinessFinance\VehicleSetting;
use App\Models\Vehicle;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Profit analysis and new-vehicle planning.
 *
 * All projections are estimates from past figures and the numbers entered in
 * a plan; they are not financial advice.
 */
class GrowthPlanner
{
    public function __construct(
        private readonly BusinessVehicles $businessVehicles,
        private readonly ProfitLossService $profitLoss,
        private readonly ReserveBalanceService $reserves,
    ) {
    }

    /**
     * How each business vehicle performed over the last 12 full months,
     * as monthly averages (only months the vehicle was in the business).
     */
    public function analysis(): array
    {
        $period = Period::lastTwelveMonths();
        $vehicles = $this->businessVehicles->all();
        $pl = $this->profitLoss->build($vehicles, $period);

        $rows = $vehicles->map(function (Vehicle $v) use ($pl) {
            $data = $pl['vehicles'][$v->id];
            $t = $data['total'];
            $n = max(1, (int) $t['active_months']);
            $lossMonths = collect($data['months'])->filter(fn ($c) => $c['active_months'] > 0 && $c['mgmt_net'] < 0)->count();
            $bestMonth = collect($data['months'])->filter(fn ($c) => $c['active_months'] > 0)->sortByDesc('mgmt_net')->keys()->first();
            $worstMonth = collect($data['months'])->filter(fn ($c) => $c['active_months'] > 0)->sortBy('mgmt_net')->keys()->first();

            return [
                'vehicle' => $v,
                'months' => (int) $t['active_months'],
                'rent' => $t['earned'] / $n,
                'target' => $t['target'] / $n,
                'running' => $t['operating'] / $n,
                'allocations' => ($t['insurance_alloc'] + $t['licence_alloc']) / $n,
                'finance_interest' => $t['finance_interest'] / $n,
                'profit' => $t['mgmt_net'] / $n,
                'margin' => $t['earned'] > 0 ? $t['mgmt_net'] / $t['earned'] * 100 : null,
                'collection_rate' => $t['target'] > 0 ? $t['earned'] / $t['target'] * 100 : null,
                'loss_months' => $lossMonths,
                'best_month' => $bestMonth,
                'worst_month' => $worstMonth,
            ];
        })->values();

        $vehicleMonths = max(1, (int) $pl['total']['active_months']);
        $drawings = $this->profitLoss->netOwnerDrawings($period);
        $monthsInPeriod = count($period->months());
        $cashGain = $pl['total']['cash_net'] / $monthsInPeriod;
        $drawingsPerMonth = $drawings / $monthsInPeriod;
        $savingMonths = $monthsInPeriod;

        // After a fresh start, how much the business can save comes only from
        // full months since the fresh start - never from the old history.
        $fresh = FreshStart::date();
        if ($fresh) {
            $lastFull = CarbonImmutable::today()->startOfMonth()->subMonth();
            $savingMonths = $fresh->startOfMonth()->lessThanOrEqualTo($lastFull)
                ? (int) $fresh->startOfMonth()->diffInMonths($lastFull) + 1
                : 0;
            if ($savingMonths > 0) {
                $since = Period::between($fresh->format('Y-m'), $lastFull->format('Y-m'));
                $cashGain = $this->profitLoss->build($vehicles, $since)['total']['cash_net'] / $savingMonths;
                $drawingsPerMonth = $this->profitLoss->netOwnerDrawings($since) / $savingMonths;
            } else {
                $cashGain = 0.0;
                $drawingsPerMonth = 0.0;
            }
        }

        return [
            'period' => $period,
            'history' => $pl['history'],
            'fresh_start' => $fresh,
            'saving_months' => $savingMonths,
            'rows' => $rows,
            'total' => $pl['total'],
            'avg_running_per_vehicle' => $pl['total']['operating'] / $vehicleMonths,
            'avg_rent_per_vehicle' => $pl['total']['earned'] / $vehicleMonths,
            'avg_monthly_cash_gain' => $cashGain,
            'avg_monthly_drawings' => $drawingsPerMonth,
            'avg_monthly_cash_kept' => $cashGain - $drawingsPerMonth,
        ];
    }

    public function growthFund(): ?array
    {
        $line = $this->reserves->summary(new Period(now()->year))->firstWhere('fund.key', 'growth');

        return $line ? ['fund' => $line['fund'], 'balance' => $line['current']] : null;
    }

    /**
     * Figures for one plan. $analysis comes from analysis(), $growth from growthFund().
     */
    public function evaluate(VehiclePlan $plan, array $analysis, ?array $growth): array
    {
        $running = $plan->expected_monthly_running_cost !== null
            ? (float) $plan->expected_monthly_running_cost
            : (float) $analysis['avg_running_per_vehicle'];
        $insurance = (float) $plan->insurance_premium / 12;
        $licence = (float) $plan->licence_annual_cost / 12;
        $installment = (float) $plan->monthly_installment;
        $rent = (float) $plan->expected_monthly_rent;

        $monthlyCostWithFinance = $installment + $running + $insurance + $licence;

        // Down payment saving (shared growth fund).
        $saved = (float) ($growth['balance'] ?? 0);
        $remaining = max(0, (float) $plan->down_payment - $saved);
        $fundTarget = $growth['fund']->monthly_target ?? null;
        $savingRate = $fundTarget !== null ? (float) $fundTarget : max(0, (float) $analysis['avg_monthly_cash_kept']);
        $monthsToSave = $remaining <= 0 ? 0 : ($savingRate > 0 ? (int) ceil($remaining / $savingRate) : null);

        // Repayment progress once purchased.
        $paidCount = $plan->payments->count();
        $paidTotal = (float) $plan->payments->sum('amount');

        return [
            'financed' => $plan->financedAmount(),
            'total_repayable' => $plan->totalRepayable(),
            'total_interest' => $plan->totalInterest(),
            'interest_per_month' => $plan->interestPerInstallment(),
            'total_cost' => (float) $plan->down_payment + $plan->totalRepayable(),
            'running' => $running,
            'running_from_history' => $plan->expected_monthly_running_cost === null,
            'insurance_month' => $insurance,
            'licence_month' => $licence,
            'monthly_cost_with_finance' => $monthlyCostWithFinance,
            'monthly_left_with_finance' => $rent - $monthlyCostWithFinance,
            'monthly_left_after_finance' => $rent - $running - $insurance - $licence,
            'break_even_rent' => $monthlyCostWithFinance,
            'profit_per_month' => $rent - $running - $insurance - $licence - $plan->interestPerInstallment(),
            'saved' => min($saved, (float) $plan->down_payment),
            'saved_pct' => (float) $plan->down_payment > 0 ? min(100, $saved / (float) $plan->down_payment * 100) : 100,
            'remaining_to_save' => $remaining,
            'saving_rate' => $savingRate,
            'saving_rate_source' => $fundTarget !== null ? 'growth fund monthly target' : 'average cash kept per month (last 12 months)',
            'months_to_save' => $monthsToSave,
            'ready_date' => $monthsToSave !== null ? CarbonImmutable::today()->addMonths($monthsToSave) : null,
            'paid_count' => $paidCount,
            'paid_total' => $paidTotal,
            'installments_left' => max(0, (int) $plan->installment_months - $paidCount),
            'balance_left' => max(0, $plan->totalRepayable() - $paidTotal),
            'finance_end' => $plan->finance_start_date ? $plan->finance_start_date->copy()->addMonths(max(0, (int) $plan->installment_months - 1)) : null,
        ];
    }

    /**
     * The vehicle was bought: add it to Business Finance and optionally take the
     * down payment from the growth fund. One transaction.
     */
    public function markPurchased(VehiclePlan $plan, array $data, ?int $userId): void
    {
        $vehicle = Vehicle::query()->findOrFail($data['vehicle_id']);

        if (BusinessVehicles::isExcludedPlate($vehicle->plate_no)) {
            throw ValidationException::withMessages(['vehicle_id' => 'This vehicle can never be part of Business Finance.']);
        }
        if (in_array($vehicle->id, $this->businessVehicles->ids(), true)) {
            throw ValidationException::withMessages(['vehicle_id' => 'This vehicle is already in Business Finance.']);
        }

        DB::transaction(function () use ($plan, $data, $vehicle, $userId) {
            $start = CarbonImmutable::parse($data['finance_start_date']);

            VehicleSetting::query()->updateOrCreate(['vehicle_id' => $vehicle->id], [
                'monthly_rent_target' => $plan->expected_monthly_rent,
                'insurance_premium' => $plan->insurance_premium,
                'insurance_renewal_month' => (int) $data['insurance_renewal_month'],
                'licence_annual_cost' => $plan->licence_annual_cost,
                'licence_renewal_month' => (int) $data['licence_renewal_month'],
                'added_manually' => true,
                'business_since' => $start->startOfMonth()->toDateString(),
            ]);

            $plan->update([
                'status' => 'purchased',
                'vehicle_id' => $vehicle->id,
                'finance_start_date' => $start->toDateString(),
            ]);

            if (!empty($data['take_from_growth_fund'])) {
                // funds() creates the standard funds if they do not exist yet.
                $fund = $this->reserves->funds()->firstWhere('key', 'growth');
                ReserveMovement::create([
                    'reserve_fund_id' => $fund->id,
                    'date' => $data['purchase_date'] ?? $start->toDateString(),
                    'type' => 'withdrawal',
                    'amount' => $plan->down_payment,
                    'vehicle_id' => $vehicle->id,
                    'note' => "Down payment: {$plan->name}",
                    'created_by' => $userId,
                ]);
            }
        });
    }

    public function recordInstallment(VehiclePlan $plan, array $data, ?int $userId): FinancePayment
    {
        if ($plan->status !== 'purchased' || !$plan->vehicle_id) {
            throw ValidationException::withMessages(['amount' => 'Mark the plan as purchased before recording installments.']);
        }

        return FinancePayment::create([
            'vehicle_plan_id' => $plan->id,
            'vehicle_id' => $plan->vehicle_id,
            'date' => $data['date'],
            'amount' => $data['amount'],
            'note' => $data['note'] ?? null,
            'created_by' => $userId,
        ]);
    }

    /** Records an owner withdrawal; a withdrawal from a reserve also reduces that fund. */
    public function recordDrawing(array $data, ?int $userId): OwnerDrawing
    {
        return DB::transaction(function () use ($data, $userId) {
            $movementId = null;
            if ($data['source'] === 'reserve') {
                $movementId = ReserveMovement::create([
                    'reserve_fund_id' => $data['reserve_fund_id'],
                    'date' => $data['date'],
                    'type' => 'withdrawal',
                    'amount' => $data['amount'],
                    'note' => 'Owner withdrawal: ' . $data['purpose'],
                    'created_by' => $userId,
                ])->id;
            }

            return OwnerDrawing::create([
                'date' => $data['date'],
                'amount' => $data['amount'],
                'source' => $data['source'],
                'reserve_fund_id' => $data['source'] === 'reserve' ? $data['reserve_fund_id'] : null,
                'reserve_movement_id' => $movementId,
                'purpose' => $data['purpose'],
                'to_repay' => !empty($data['to_repay']),
                'note' => $data['note'] ?? null,
                'created_by' => $userId,
            ]);
        });
    }

    public function deleteDrawing(OwnerDrawing $drawing): void
    {
        DB::transaction(function () use ($drawing) {
            if ($drawing->reserve_movement_id) {
                ReserveMovement::query()->whereKey($drawing->reserve_movement_id)->delete();
            }
            $drawing->delete();
        });
    }

    /**
     * The owner puts money back into the business: into business cash, or back
     * into a savings fund (recorded as a contribution to that fund).
     */
    public function recordRepayment(array $data, ?int $userId): \App\Models\BusinessFinance\OwnerRepayment
    {
        return DB::transaction(function () use ($data, $userId) {
            $movementId = null;
            if ($data['destination'] === 'reserve') {
                $movementId = ReserveMovement::create([
                    'reserve_fund_id' => $data['reserve_fund_id'],
                    'date' => $data['date'],
                    'type' => 'contribution',
                    'amount' => $data['amount'],
                    'note' => 'Owner put money back',
                    'created_by' => $userId,
                ])->id;
            }

            return \App\Models\BusinessFinance\OwnerRepayment::create([
                'owner_drawing_id' => $data['owner_drawing_id'] ?? null,
                'date' => $data['date'],
                'amount' => $data['amount'],
                'destination' => $data['destination'],
                'reserve_fund_id' => $data['destination'] === 'reserve' ? $data['reserve_fund_id'] : null,
                'reserve_movement_id' => $movementId,
                'note' => $data['note'] ?? null,
                'created_by' => $userId,
            ]);
        });
    }

    public function deleteRepayment(\App\Models\BusinessFinance\OwnerRepayment $repayment): void
    {
        DB::transaction(function () use ($repayment) {
            if ($repayment->reserve_movement_id) {
                ReserveMovement::query()->whereKey($repayment->reserve_movement_id)->delete();
            }
            $repayment->delete();
        });
    }

    public function plans(): Collection
    {
        return VehiclePlan::query()
            ->with(['vehicle', 'payments'])
            ->orderByRaw("CASE status WHEN 'purchased' THEN 0 WHEN 'planning' THEN 1 ELSE 2 END")
            ->orderByDesc('id')
            ->get();
    }
}
