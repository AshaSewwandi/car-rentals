<?php

namespace App\Services\BusinessFinance;

use App\Models\BusinessFinance\FinancePayment;
use App\Models\BusinessFinance\OwnerDrawing;
use App\Models\Payment;
use App\Models\VehicleMaintenance;
use Illuminate\Support\Collection;

/**
 * Server-side Business Finance figures, per vehicle per month.
 *
 * Two views, never mixed:
 *
 *  CASH VIEW
 *    cash_net = cash_in - cash_out - finance_paid
 *    cash_in  = rent actually received, by payment date (payments.paid_date)
 *    cash_out = every cost actually paid, by date (vehicle_maintenances.service_date),
 *               including insurance and licence payments
 *    finance_paid = leasing/finance installments actually paid (bf_finance_payments)
 *
 *  MANAGEMENT P&L
 *    mgmt_net = earned - operating - insurance_alloc - licence_alloc - finance_interest
 *    earned          = rent received for that rental month (payments.month)
 *    operating       = costs actually incurred, excluding insurance/licence payments
 *    insurance_alloc = annual premium / 12 per started month
 *    licence_alloc   = annual licence cost / 12 per started month
 *    finance_interest = interest share of each installment paid (flat split);
 *                       the rest of the installment repays the loan, not an expense
 *
 * Targets and allocations start from the month a vehicle joined Business
 * Finance (business_since) for vehicles added later.
 *
 * Owner withdrawals are business-level, not per vehicle, and are never
 * expenses: see ownerDrawings().
 *
 * Insurance/licence payments appear only in Cash View, so the renewal month is
 * never charged twice. Reserve movements are transfers, not expenses, and are
 * not read here at all.
 *
 * Sources: payments via rentals (monthly rentals only; short-term bookings are
 * excluded by owner decision) and vehicle_maintenances (single cost source:
 * the expenses table duplicates the same jobs, so it is not read).
 */
class ProfitLossService
{
    public const FIELDS = [
        'target', 'due', 'earned', 'outstanding',
        'cash_in', 'cash_out',
        'operating', 'insurance_alloc', 'licence_alloc', 'insurance_paid', 'licence_paid',
        'finance_paid', 'finance_interest',
        'mgmt_net', 'cash_net',
        'active_months',
    ];

    /**
     * @return array{
     *   months: string[],
     *   vehicles: array<int, array{months: array<string, array>, total: array}>,
     *   monthly: array<string, array>,
     *   total: array,
     *   categories: array<string, float>,
     *   expenses: Collection,
     *   payments: Collection,
     * }
     */
    public function build(Collection $vehicles, Period $period, ?string $category = null): array
    {
        $months = $period->months();
        $ids = $vehicles->pluck('id')->all();
        $today = now()->toDateString();
        $start = $period->start()->toDateString();
        $end = $period->end()->toDateString();

        $grid = [];
        foreach ($vehicles as $vehicle) {
            $s = $vehicle->bf_settings;
            foreach ($months as $ym) {
                $elapsed = $period->isElapsed($ym) && (!$s['business_since'] || $ym >= $s['business_since']);
                $grid[$vehicle->id][$ym] = array_fill_keys(self::FIELDS, 0.0) + ['categories' => []];
                $grid[$vehicle->id][$ym]['target'] = $elapsed ? $s['monthly_rent_target'] : 0.0;
                $grid[$vehicle->id][$ym]['insurance_alloc'] = $elapsed ? $s['insurance_premium'] / 12 : 0.0;
                $grid[$vehicle->id][$ym]['licence_alloc'] = $elapsed ? $s['licence_annual_cost'] / 12 : 0.0;
                $grid[$vehicle->id][$ym]['active_months'] = $elapsed ? 1.0 : 0.0;
            }
        }

        // --- Rent: monthly rental payments for business vehicles only ---------
        $payments = Payment::query()
            ->select('payments.*', 'rentals.vehicle_id')
            ->join('rentals', 'rentals.id', '=', 'payments.rental_id')
            ->whereIn('rentals.vehicle_id', $ids ?: [0])
            ->where(function ($q) use ($months, $start, $end) {
                $q->whereIn('payments.month', $months)
                    ->orWhereBetween('payments.paid_date', [$start, $end]);
            })
            ->with('rental.customer')
            ->orderBy('payments.due_date')
            ->get();

        foreach ($payments as $p) {
            $paid = (float) ($p->paid_amount ?? 0);
            $amount = (float) $p->amount;

            if (isset($grid[$p->vehicle_id][$p->month])) {
                $cell = &$grid[$p->vehicle_id][$p->month];
                $cell['due'] += $amount;
                $cell['earned'] += $paid;
                if ($p->due_date && $p->due_date->toDateString() <= $today) {
                    $cell['outstanding'] += max(0, $amount - $paid);
                }
                unset($cell);
            }

            if ($p->paid_date && $paid > 0) {
                $paidYm = $p->paid_date->format('Y-m');
                if (isset($grid[$p->vehicle_id][$paidYm])) {
                    $grid[$p->vehicle_id][$paidYm]['cash_in'] += $paid;
                }
            }

            $p->setAttribute('bf_status', self::paymentStatus($amount, $paid, $p->due_date?->toDateString(), $today));
        }

        // --- Costs: vehicle_maintenances for business vehicles only ----------
        $expenses = VehicleMaintenance::query()
            ->whereIn('vehicle_id', $ids ?: [0])
            ->whereBetween('service_date', [$start, $end])
            ->orderBy('service_date')
            ->get()
            ->each(fn ($e) => $e->setAttribute('bf_category', ExpenseClassifier::classify($e->part_name)));

        foreach ($expenses as $e) {
            $ym = $e->service_date->format('Y-m');
            if (!isset($grid[$e->vehicle_id][$ym])) {
                continue;
            }
            $cell = &$grid[$e->vehicle_id][$ym];
            $amount = (float) $e->amount;
            $cat = $e->bf_category;

            $cell['cash_out'] += $amount;
            $cell['categories'][$cat] = ($cell['categories'][$cat] ?? 0) + $amount;

            if ($cat === 'insurance') {
                $cell['insurance_paid'] += $amount;
            } elseif ($cat === 'licence') {
                $cell['licence_paid'] += $amount;
            } else {
                $cell['operating'] += $amount;
            }
            unset($cell);
        }

        // --- Finance installments actually paid ------------------------------
        $financePayments = FinancePayment::query()
            ->with('plan')
            ->whereIn('vehicle_id', $ids ?: [0])
            ->whereBetween('date', [$start, $end])
            ->get();

        foreach ($financePayments as $fp) {
            $ym = $fp->date->format('Y-m');
            if (!isset($grid[$fp->vehicle_id][$ym])) {
                continue;
            }
            $amount = (float) $fp->amount;
            $grid[$fp->vehicle_id][$ym]['finance_paid'] += $amount;
            $grid[$fp->vehicle_id][$ym]['finance_interest'] += min($amount, $fp->plan?->interestPerInstallment() ?? 0.0);
        }

        // --- Derived figures and roll-ups ------------------------------------
        $result = ['months' => $months, 'vehicles' => [], 'monthly' => [], 'total' => self::blank(), 'categories' => []];
        foreach ($months as $ym) {
            $result['monthly'][$ym] = self::blank();
        }

        foreach ($grid as $vehicleId => $rows) {
            $vehicleTotal = self::blank();
            foreach ($rows as $ym => $cell) {
                $cell['mgmt_net'] = $cell['earned'] - $cell['operating'] - $cell['insurance_alloc'] - $cell['licence_alloc'] - $cell['finance_interest'];
                $cell['cash_net'] = $cell['cash_in'] - $cell['cash_out'] - $cell['finance_paid'];
                $rows[$ym] = $cell;

                self::add($vehicleTotal, $cell);
                self::add($result['monthly'][$ym], $cell);
                self::add($result['total'], $cell);
            }
            $result['vehicles'][$vehicleId] = ['months' => $rows, 'total' => $vehicleTotal];
        }

        $result['categories'] = $result['total']['categories'];
        arsort($result['categories']);

        $result['expenses'] = $category
            ? $expenses->where('bf_category', $category)->values()
            : $expenses;
        $result['filtered_expense_total'] = (float) $result['expenses']->sum('amount');
        $result['payments'] = $payments;
        $result['finance_payments'] = $financePayments;

        return $result;
    }

    /** Owner withdrawals in the period (business-level; never an expense). */
    public function ownerDrawings(Period $period): Collection
    {
        return OwnerDrawing::query()
            ->with('fund')
            ->whereBetween('date', [$period->start()->toDateString(), $period->end()->toDateString()])
            ->orderByDesc('date')
            ->get();
    }

    public static function paymentStatus(float $amount, float $paid, ?string $dueDate, string $today): string
    {
        if ($paid >= $amount && $amount > 0) {
            return 'paid';
        }
        if ($paid > 0) {
            return 'partial';
        }

        return $dueDate !== null && $dueDate < $today ? 'overdue' : 'pending';
    }

    private static function blank(): array
    {
        return array_fill_keys(self::FIELDS, 0.0) + ['categories' => []];
    }

    private static function add(array &$into, array $cell): void
    {
        foreach (self::FIELDS as $f) {
            $into[$f] += $cell[$f];
        }
        foreach ($cell['categories'] as $cat => $amount) {
            $into['categories'][$cat] = ($into['categories'][$cat] ?? 0) + $amount;
        }
    }
}
