<?php

namespace App\Services\BusinessFinance;

use App\Models\Payment;
use App\Models\Vehicle;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class DashboardService
{
    public function __construct(
        private readonly BusinessVehicles $businessVehicles,
        private readonly ReserveBalanceService $reserves,
        private readonly ProfitLossService $profitLoss,
    ) {
    }

    private ?ServiceSchedule $serviceSchedule = null;

    public function services(): ServiceSchedule
    {
        return $this->serviceSchedule ??= app(ServiceSchedule::class);
    }

    /** Alerts for business vehicles only. Each: [level, title, detail, url?] */
    public function alerts(Collection $reserveSummary): array
    {
        $vehicles = $this->businessVehicles->all();
        $today = CarbonImmutable::today();
        $renewalDays = (int) config('business_finance.renewal_alert_days', 45);
        $serviceDays = (int) config('business_finance.service_alert_days', 30);
        $alerts = [];

        foreach ($vehicles as $v) {
            $s = $v->bf_settings;
            foreach ([
                ['Insurance', $v->tracker_insurance_expires, $s['insurance_renewal_month'], $s['insurance_premium']],
                ['Licence', $v->tracker_license_expires, $s['licence_renewal_month'], $s['licence_annual_cost']],
            ] as [$type, $date, $month, $amount]) {
                $due = $date ? CarbonImmutable::parse($date) : null;
                if ($due) {
                    $days = (int) $today->diffInDays($due, false);
                    if ($days < 0) {
                        $alerts[] = ['critical', "{$type} overdue - {$v->plate_no}", "Renewal date {$due->format('d M Y')} passed " . abs($days) . ' days ago. If it was renewed, click Mark as renewed on the Insurance & Licence page.'];
                    } elseif ($days <= $renewalDays) {
                        $alerts[] = ['warning', "{$type} renewal due - {$v->plate_no}", "Due {$due->format('d M Y')} (in {$days} days). Expected about LKR " . number_format($amount, 2) . '.'];
                    }
                } else {
                    $monthName = CarbonImmutable::create(null, $month, 1)->format('F');
                    $alerts[] = ['info', "{$type} date not set - {$v->plate_no}", "Renews in {$monthName}. Enter the actual renewal date on the vehicle record to get reminders."];
                }
            }

            // Service: the same Service Tracker as the DAGPS KM Logs page.
            $svc = $this->services()->forVehicle($v);
            $newer = $svc['newer_maintenance']
                ? ' A service on ' . CarbonImmutable::parse($svc['newer_maintenance']->service_date)->format('d M Y') . ' is on the Maintenance page but not marked on DAGPS KM Logs - mark it there if it was done.'
                : '';
            if (!$svc['last_date']) {
                $alerts[] = ['info', "No service marked - {$v->plate_no}", 'Mark the last service on the DAGPS KM Logs page to get service reminders.' . $newer];
            } elseif ($svc['overdue'] || $svc['days'] <= $serviceDays) {
                $kmText = $svc['km_since'] !== null
                    ? number_format($svc['km_since']) . ' of ' . number_format($svc['interval_km']) . ' km driven since the last service on ' . $svc['last_date']->format('d M Y') . '. '
                    : '';
                $alerts[] = $svc['overdue']
                    ? ['warning', "Service overdue - {$v->plate_no}", $kmText . 'Was due ' . $svc['next']->format('d M Y') . '. When it is done, mark it on DAGPS KM Logs.' . $newer]
                    : ['info', "Service due - {$v->plate_no}", $kmText . 'Next service about ' . $svc['next']->format('d M Y') . ' (in ' . $svc['days'] . ' days).' . $newer];
            }
        }

        $freshStart = FreshStart::date();
        $unpaid = fn () => Payment::query()
            ->join('rentals', 'rentals.id', '=', 'payments.rental_id')
            ->whereIn('rentals.vehicle_id', $this->businessVehicles->ids() ?: [0])
            ->where('payments.due_date', '<', $today->toDateString())
            ->whereRaw('COALESCE(payments.paid_amount, 0) < payments.amount')
            ->selectRaw('COUNT(*) as n, SUM(payments.amount - COALESCE(payments.paid_amount, 0)) as total');
        $old = $freshStart ? $unpaid()->where('payments.month', '<', $freshStart->format('Y-m'))->first() : null;

        $overdue = Payment::query()
            ->join('rentals', 'rentals.id', '=', 'payments.rental_id')
            ->whereIn('rentals.vehicle_id', $this->businessVehicles->ids() ?: [0])
            ->where('payments.due_date', '<', $today->toDateString())
            ->whereRaw('COALESCE(payments.paid_amount, 0) < payments.amount')
            ->when($freshStart, fn ($q) => $q->where('payments.month', '>=', $freshStart->format('Y-m')))
            ->selectRaw('COUNT(*) as n, SUM(payments.amount - COALESCE(payments.paid_amount, 0)) as total')
            ->first();

        if ($overdue && (int) $overdue->n > 0) {
            $alerts[] = ['critical', 'Outstanding rent', "{$overdue->n} rental payment(s) past due, LKR " . number_format((float) $overdue->total, 2) . ' unpaid in total.'];
        }

        if ($freshStart && $old && (int) $old->n > 0) {
            $alerts[] = ['info', 'Old unpaid rent (before the fresh start)', "{$old->n} payment(s), LKR " . number_format((float) $old->total, 2) . ' from before ' . $freshStart->format('d M Y') . '. Not part of the new figures; if a tenant pays it now, it counts as new income.'];
        }

        foreach ($reserveSummary->where('low', true) as $line) {
            $alerts[] = ['warning', "Low reserve - {$line['fund']->name}", 'Balance LKR ' . number_format($line['current'], 2) . ' is below the threshold of LKR ' . number_format((float) $line['fund']->low_balance_threshold, 2) . '.'];
        }

        // Emergency fund below the suggested level (a set level is covered by the low-reserve alert above).
        $emergency = $this->emergencyBuffer();
        if (!$emergency['is_set'] && $emergency['short'] > 0) {
            $alerts[] = ['warning', 'Emergency fund too low', 'Keep at least LKR ' . number_format($emergency['target'], 2) . ' for unexpected breakdowns. It is short by LKR ' . number_format($emergency['short'], 2) . '.'];
        }

        $rank = ['critical' => 0, 'warning' => 1, 'info' => 2];
        usort($alerts, fn ($a, $b) => $rank[$a[0]] <=> $rank[$b[0]]);

        return $alerts;
    }

    /**
     * Insurance and licence payments expected in the next 12 months, from the
     * vehicle's renewal date when set, otherwise the configured renewal month.
     */
    public function renewalForecast(): Collection
    {
        $today = CarbonImmutable::today();
        $horizon = $today->addMonths(12);
        $rows = collect();

        foreach ($this->businessVehicles->all() as $v) {
            $s = $v->bf_settings;
            foreach ([
                ['Insurance', $v->tracker_insurance_expires, $s['insurance_renewal_month'], $s['insurance_premium']],
                ['Licence', $v->tracker_license_expires, $s['licence_renewal_month'], $s['licence_annual_cost']],
            ] as [$type, $date, $month, $amount]) {
                $due = $this->nextDue($date ? CarbonImmutable::parse($date) : null, $month, $today);
                if ($due->lessThanOrEqualTo($horizon)) {
                    $rows->push([
                        'vehicle' => $v,
                        'type' => $type,
                        'due' => $due,
                        'date_known' => (bool) $date,
                        'amount' => $amount,
                    ]);
                }
            }
        }

        return $rows->sortBy('due')->values();
    }

    /**
     * Known payments coming up in the next $months months, and how much cash to
     * keep aside for each.
     *
     * Each item: type, label, vehicle, due, amount, estimate, overdue,
     * covered (by the matching reserve fund), to_hold, per_month.
     * Reserve balances cover the earliest items first. per_month spreads the
     * uncovered amount evenly over the months left until it is due (this month
     * included); overdue items must be held in full now.
     */
    public function upcomingPayments(int $months = 12): Collection
    {
        $today = CarbonImmutable::today();
        $horizon = $today->addMonths($months)->endOfMonth();
        $items = collect();

        // Insurance and licence renewals.
        foreach ($this->renewalForecast() as $f) {
            if ($f['due']->greaterThan($horizon) || $f['amount'] <= 0) {
                continue;
            }
            $items->push([
                'type' => strtolower($f['type']),
                'label' => $f['type'] . ' renewal',
                'vehicle' => $f['vehicle']->plate_no,
                'due' => $f['due'],
                'amount' => (float) $f['amount'],
                'estimate' => false,
                'date_known' => $f['date_known'],
                'overdue' => $f['date_known'] && $f['due']->lessThan($today),
            ]);
        }

        // Lease / finance installments still to pay.
        $plans = \App\Models\BusinessFinance\VehiclePlan::query()
            ->with(['vehicle', 'payments'])
            ->where('status', 'purchased')
            ->whereNotNull('finance_start_date')
            ->get();

        foreach ($plans as $plan) {
            $paid = $plan->payments->count();
            $start = CarbonImmutable::parse($plan->finance_start_date);
            for ($i = $paid; $i < (int) $plan->installment_months; $i++) {
                $due = $start->addMonthsNoOverflow($i);
                if ($due->greaterThan($horizon)) {
                    break;
                }
                $items->push([
                    'type' => 'finance',
                    'label' => 'Lease installment ' . ($i + 1) . ' of ' . $plan->installment_months,
                    'vehicle' => $plan->vehicle?->plate_no ?? $plan->name,
                    'due' => $due,
                    'amount' => (float) $plan->monthly_installment,
                    'estimate' => false,
                    'date_known' => true,
                    'overdue' => $due->lessThan($today),
                ]);
            }
        }

        // Next service, estimated from that vehicle's past service bills.
        $services = \App\Models\VehicleMaintenance::query()
            ->whereIn('vehicle_id', $this->businessVehicles->ids() ?: [0])
            ->get()
            ->filter(fn ($e) => ExpenseClassifier::classify($e->part_name) === 'service');
        $overallService = (float) $services->avg('amount');

        foreach ($this->businessVehicles->all() as $v) {
            $due = $this->services()->forVehicle($v)['next'];
            if (!$due || $due->greaterThan($horizon)) {
                continue;
            }
            $own = $services->where('vehicle_id', $v->id);
            $amount = $own->isNotEmpty() ? (float) $own->avg('amount') : $overallService;
            if ($amount <= 0) {
                continue;
            }
            $items->push([
                'type' => 'service',
                'label' => 'Service',
                'vehicle' => $v->plate_no,
                'due' => $due,
                'amount' => $amount,
                'estimate' => true,
                'date_known' => true,
                'overdue' => $due->lessThan($today),
            ]);
        }

        // Use reserve balances against the earliest items first.
        $fundFor = ['insurance' => 'insurance', 'licence' => 'licence', 'service' => 'repairs'];
        $balances = $this->reserves->summary(new Period($today->year))
            ->mapWithKeys(fn ($line) => [$line['fund']->key => max(0, $line['current'])])
            ->all();
        $thisMonth = $today->startOfMonth();

        return $items->sortBy('due')->values()->map(function (array $item) use (&$balances, $fundFor, $thisMonth) {
            $key = $fundFor[$item['type']] ?? null;
            $covered = $key ? min($item['amount'], $balances[$key] ?? 0) : 0.0;
            if ($key) {
                $balances[$key] = ($balances[$key] ?? 0) - $covered;
            }
            $toHold = $item['amount'] - $covered;
            $monthsLeft = $item['overdue'] ? 1 : max(1, (int) $thisMonth->diffInMonths($item['due']->startOfMonth()) + 1);

            return $item + [
                'fund' => $key,
                'covered' => $covered,
                'to_hold' => $toHold,
                'months_left' => $monthsLeft,
                'per_month' => $toHold / $monthsLeft,
            ];
        });
    }

    /**
     * Business cash since the fresh start (null when no fresh start is set).
     *
     *   cash now  = opening cash + rent received - expenses paid - installments - owner withdrawals
     *   reserves  = what is set aside in the reserve funds today
     *   free cash = cash now - reserves
     */
    public function businessCash(): ?array
    {
        $start = FreshStart::date();
        if (!$start) {
            return null;
        }

        $today = CarbonImmutable::today();
        $period = Period::between($start->format('Y-m'), max($start, $today)->format('Y-m'));
        $total = $this->profitLoss->build($this->businessVehicles->all(), $period)['total'];
        $drawings = $this->profitLoss->netOwnerDrawings($period);
        $opening = FreshStart::openingCash();
        $reserves = (float) $this->reserves->summary(new Period($today->year))->sum('current');

        $cash = $opening + $total['cash_in'] - $total['cash_out'] - $total['finance_paid'] - $drawings;

        return [
            'start' => $start,
            'opening' => $opening,
            'cash_in' => $total['cash_in'],
            'cash_out' => $total['cash_out'] + $total['finance_paid'],
            'drawings' => $drawings,
            'profit' => $total['mgmt_net'],
            'cash' => $cash,
            'reserves' => $reserves,
            'free' => $cash - $reserves,
        ];
    }

    /** Months over which an emergency-fund shortfall is built back up. */
    public const EMERGENCY_REBUILD_MONTHS = 3;

    /**
     * The amount to keep in the Business emergency reserve at all times, for
     * unexpected breakdowns.
     *
     * Uses the fund's low-balance alert level when set. Otherwise suggests the
     * larger of: the biggest single repair in the last 12 months, or three months
     * of average repair costs for all business vehicles - rounded up to 5,000.
     */
    public function emergencyBuffer(): array
    {
        $since = CarbonImmutable::today()->subMonths(12)->toDateString();
        $repairs = \App\Models\VehicleMaintenance::query()
            ->whereIn('vehicle_id', $this->businessVehicles->ids() ?: [0])
            ->where('service_date', '>=', $since)
            ->get()
            ->reject(fn ($e) => ExpenseClassifier::isAllocated(ExpenseClassifier::classify($e->part_name)));

        $largest = $repairs->sortByDesc('amount')->first();
        $threeMonths = (float) $repairs->sum('amount') / 12 * 3;
        $suggested = (float) (ceil(max((float) ($largest->amount ?? 0), $threeMonths) / 5000) * 5000);

        $line = $this->reserves->summary(new Period(now()->year))->firstWhere('fund.key', 'emergency');
        $fund = $line['fund'] ?? null;
        $isSet = $fund && $fund->low_balance_threshold !== null;
        $target = $isSet ? (float) $fund->low_balance_threshold : $suggested;
        $balance = (float) ($line['current'] ?? 0);
        $short = max(0, $target - max(0, $balance));

        return [
            'fund' => $fund,
            'target' => $target,
            'is_set' => $isSet,
            'suggested' => $suggested,
            'largest_repair' => $largest,
            'three_month_repairs' => $threeMonths,
            'balance' => $balance,
            'short' => $short,
            'per_month' => $short / self::EMERGENCY_REBUILD_MONTHS,
        ];
    }

    private function nextDue(?CarbonImmutable $date, int $month, CarbonImmutable $today): CarbonImmutable
    {
        if ($date) {
            // Overdue dates stay as they are so they remain visible.
            return $date;
        }
        $candidate = CarbonImmutable::create($today->year, $month, 1);

        return $candidate->lessThan($today->startOfMonth()) ? $candidate->addYear() : $candidate;
    }
}
