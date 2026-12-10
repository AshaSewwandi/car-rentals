<?php

namespace App\Services\BusinessFinance;

use App\Models\BusinessFinance\VehicleSetting;
use App\Models\Vehicle;
use Illuminate\Support\Collection;

/**
 * The single place that decides which vehicles belong to Business Finance.
 *
 * A vehicle is included when it is on the config allow-list (by plate) OR has
 * been added from the Business Finance pages (bf_vehicle_settings.added_manually).
 * Plates on the excluded list - the personal Aqua CAV-3227 - are never included.
 */
class BusinessVehicles
{
    private ?Collection $vehicles = null;

    public static function normalizePlate(?string $plate): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $plate));
    }

    public static function isExcludedPlate(?string $plate): bool
    {
        $excluded = array_map([self::class, 'normalizePlate'], config('business_finance.excluded_plates', []));

        return in_array(self::normalizePlate($plate), $excluded, true);
    }

    /** Normalized plate => config defaults, minus anything on the excluded list. */
    public static function configuredPlates(): array
    {
        $plates = [];

        foreach (config('business_finance.vehicles', []) as $plate => $defaults) {
            $key = self::normalizePlate($plate);
            if ($key !== '' && !self::isExcludedPlate($plate)) {
                $plates[$key] = $defaults + ['plate' => $plate];
            }
        }

        return $plates;
    }

    /** Business vehicles: configured ones in config order, then added ones; each with ->bf_settings. */
    public function all(): Collection
    {
        if ($this->vehicles !== null) {
            return $this->vehicles;
        }

        $plates = self::configuredPlates();
        $order = array_flip(array_keys($plates));
        $settings = VehicleSetting::query()->get()->keyBy('vehicle_id');
        $manualIds = $settings->where('added_manually', true)->keys()->all();

        $matched = Vehicle::query()
            ->whereNotNull('plate_no')
            ->get()
            ->filter(fn (Vehicle $v) => !self::isExcludedPlate($v->plate_no)
                && (isset($plates[self::normalizePlate($v->plate_no)]) || in_array($v->id, $manualIds, true)))
            ->sortBy(fn (Vehicle $v) => [$order[self::normalizePlate($v->plate_no)] ?? 1000, $v->id])
            ->values();

        $matched->each(function (Vehicle $v) use ($plates, $settings) {
            $defaults = $plates[self::normalizePlate($v->plate_no)] ?? [];
            $row = $settings->get($v->id);
            $v->setAttribute('bf_settings', [
                'monthly_rent_target' => (float) ($row->monthly_rent_target ?? $defaults['monthly_rent_target'] ?? 0),
                'insurance_premium' => (float) ($row->insurance_premium ?? $defaults['insurance_premium'] ?? 0),
                'insurance_renewal_month' => (int) ($row->insurance_renewal_month ?? $defaults['insurance_renewal_month'] ?? 1),
                'licence_annual_cost' => (float) ($row->licence_annual_cost ?? $defaults['licence_annual_cost'] ?? 0),
                'licence_renewal_month' => (int) ($row->licence_renewal_month ?? $defaults['licence_renewal_month'] ?? 9),
                'customised' => $row !== null,
                'configured' => $defaults !== [],
                'business_since' => $row?->business_since?->format('Y-m'),
            ]);
        });

        return $this->vehicles = $matched;
    }

    public function ids(): array
    {
        return $this->all()->pluck('id')->all();
    }

    public function find(int|string|null $id): ?Vehicle
    {
        return $id === null || $id === '' ? null : $this->all()->firstWhere('id', (int) $id);
    }

    /** Vehicles that could be added to Business Finance (not already in, never the excluded plates). */
    public function candidates(): Collection
    {
        $ids = $this->ids();

        return Vehicle::query()
            ->whereNotNull('plate_no')
            ->orderBy('plate_no')
            ->get()
            ->reject(fn (Vehicle $v) => in_array($v->id, $ids, true) || self::isExcludedPlate($v->plate_no))
            ->values();
    }

    /** Plates configured but not found in the vehicles table (shown as a warning). */
    public function missingPlates(): array
    {
        $found = $this->all()->map(fn (Vehicle $v) => self::normalizePlate($v->plate_no))->all();

        return collect(self::configuredPlates())
            ->reject(fn ($cfg, $key) => in_array($key, $found, true))
            ->pluck('plate')
            ->values()
            ->all();
    }
}
