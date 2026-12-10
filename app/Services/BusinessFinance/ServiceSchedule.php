<?php

namespace App\Services\BusinessFinance;

use App\Models\GpsLog;
use App\Models\Vehicle;
use App\Models\VehicleMaintenance;
use Carbon\CarbonImmutable;

/**
 * When each business vehicle needs its next service.
 *
 * Uses the same data and calculation as the Service Tracker on the
 * DAGPS KM Logs page (GpsLogController::index), so both always agree:
 *
 *   last service  = the latest daily log marked as a service ("Mark")
 *   interval      = the vehicle's maintenance km (5,000 km when not set)
 *   km since      = km logged after the last service
 *   avg per day   = km since / days logged since
 *   next service  = latest log date + remaining km / avg per day
 *                   (the latest log date itself once the km is overdue)
 *
 * Only when there are no km logs since the last service is the next
 * service estimated by date (last service + service_fallback_months).
 *
 * A service recorded on the Maintenance page that is newer than the last
 * DAGPS mark is reported as 'newer_maintenance', so it can be marked there.
 */
class ServiceSchedule
{
    /** @var array<int, array> */
    private array $cache = [];

    public function forVehicle(Vehicle $vehicle): array
    {
        return $this->cache[$vehicle->id] ??= $this->build($vehicle);
    }

    private function build(Vehicle $vehicle): array
    {
        $today = CarbonImmutable::today();

        $intervalKm = (int) ($vehicle->tracker_maintenance_mileage ?? 0);
        if ($intervalKm <= 0) {
            $intervalKm = 5000;
        }

        $logs = GpsLog::query()
            ->where('vehicle_id', $vehicle->id)
            ->orderBy('log_date')
            ->get();

        $lastServiceLog = $logs
            ->filter(fn (GpsLog $log) => str_contains(strtolower((string) $log->note), 'service'))
            ->last();
        $lastDate = $lastServiceLog ? CarbonImmutable::parse($lastServiceLog->log_date) : null;

        $result = [
            'last_date' => $lastDate,
            'last_type' => $lastServiceLog ? $this->serviceType((string) $lastServiceLog->note) : null,
            'next' => null,
            'basis' => null,
            'km_since' => null,
            'remaining_km' => null,
            'interval_km' => $intervalKm,
            'avg_per_day' => null,
            'days' => null,
            'overdue' => false,
            'newer_maintenance' => null,
        ];

        // A newer service on the Maintenance page that was not marked on DAGPS KM Logs.
        $maintenance = VehicleMaintenance::query()
            ->where('vehicle_id', $vehicle->id)
            ->orderByDesc('service_date')
            ->get()
            ->first(fn ($e) => ExpenseClassifier::classify($e->part_name) === 'service');
        if ($maintenance && (!$lastDate || CarbonImmutable::parse($maintenance->service_date)->greaterThan($lastDate))) {
            $result['newer_maintenance'] = $maintenance;
        }

        if (!$lastDate) {
            return $result;
        }

        // Same as the DAGPS KM Logs Service Tracker.
        $usage = $logs->filter(fn (GpsLog $log) => $log->log_date->gt($lastServiceLog->log_date));
        $kmSince = (float) $usage->sum('distance_km');
        $daysLogged = $usage->pluck('log_date')->map(fn ($d) => $d->format('Y-m-d'))->unique()->count();
        $avgPerDay = $daysLogged > 0 ? round($kmSince / $daysLogged, 2) : 0;
        $remaining = max((float) $intervalKm - $kmSince, 0);
        $overdueKm = $kmSince > $intervalKm;
        $latestLogDate = $logs->last()?->log_date;

        $result['km_since'] = $kmSince;
        $result['remaining_km'] = $remaining;
        $result['avg_per_day'] = $avgPerDay;

        if ($latestLogDate && $avgPerDay > 0) {
            $latest = CarbonImmutable::parse($latestLogDate);
            $result['next'] = $overdueKm ? $latest : $latest->addDays((int) ceil($remaining / $avgPerDay));
            $result['basis'] = 'km';
        } else {
            $result['next'] = $lastDate->addMonthsNoOverflow((int) config('business_finance.service_fallback_months', 3));
            $result['basis'] = 'date';
        }

        $result['days'] = (int) $today->diffInDays($result['next'], false);
        $result['overdue'] = $overdueKm || $result['days'] < 0;

        return $result;
    }

    /** "Service: Full service | Cost: ..." -> "Full service" (same format the DAGPS page writes). */
    private function serviceType(string $note): ?string
    {
        return preg_match('/Service:\s*([^|]+)/i', $note, $m) ? trim($m[1]) : null;
    }
}
