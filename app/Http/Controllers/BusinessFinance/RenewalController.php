<?php

namespace App\Http\Controllers\BusinessFinance;

use App\Http\Controllers\Controller;
use App\Models\BusinessFinance\VehicleSetting;
use App\Models\VehicleMaintenance;
use App\Services\BusinessFinance\BusinessVehicles;
use App\Services\BusinessFinance\DashboardService;
use App\Services\BusinessFinance\ExpenseClassifier;
use App\Services\BusinessFinance\Period;
use App\Services\BusinessFinance\ReserveBalanceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RenewalController extends Controller
{
    public function index(Request $request, BusinessVehicles $businessVehicles, DashboardService $dashboard, ReserveBalanceService $reserves)
    {
        // Simple view by default; ?view=full shows the settings table and history.
        $template = $request->query('view') === 'full' ? 'business-finance.renewals.index' : 'business-finance.renewals.simple';

        $vehicles = $businessVehicles->all();

        $history = VehicleMaintenance::query()
            ->with('vehicle')
            ->whereIn('vehicle_id', $vehicles->pluck('id')->all() ?: [0])
            ->orderByDesc('service_date')
            ->get()
            ->map(fn ($e) => $e->setAttribute('bf_category', ExpenseClassifier::classify($e->part_name)))
            ->filter(fn ($e) => ExpenseClassifier::isAllocated($e->bf_category))
            ->values();

        return view($template, [
            'funds' => $reserves->summary(new Period(now()->year))->keyBy(fn ($line) => $line['fund']->key),
            'vehicles' => $vehicles,
            'history' => $history,
            'forecast' => $dashboard->renewalForecast(),
            'candidates' => $businessVehicles->candidates(),
        ]);
    }

    /**
     * One step after paying an insurance or licence renewal:
     *  - moves the vehicle's expiry date forward (the same field the Vehicles page edits),
     *  - optionally adds the payment as a cost in Vehicle Maintenance (the single cost source),
     *  - optionally takes the money from the matching savings fund, linked to that cost.
     */
    public function markRenewed(Request $request, int $vehicle, BusinessVehicles $businessVehicles, ReserveBalanceService $reserves)
    {
        $model = $businessVehicles->find($vehicle) ?? abort(404);

        $data = $request->validate([
            'type' => ['required', 'in:insurance,licence'],
            'paid_date' => ['required', 'date', 'before_or_equal:today'],
            'new_expiry' => ['required', 'date', 'after:paid_date'],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:99999999', 'required_if:record_cost,1', 'required_if:from_fund,1'],
            'record_cost' => ['nullable', 'boolean'],
            'from_fund' => ['nullable', 'boolean'],
        ], [
            'new_expiry.after' => 'The new expiry date must be after the payment date.',
            'amount.required_if' => 'Enter the amount paid.',
        ]);

        $label = $data['type'] === 'insurance' ? 'Insurance' : 'Licence';
        $amount = (float) ($data['amount'] ?? 0);
        $fromFund = 0.0;

        DB::transaction(function () use ($data, $model, $label, $amount, $reserves, $request, &$fromFund) {
            $column = $data['type'] === 'insurance' ? 'tracker_insurance_expires' : 'tracker_license_expires';
            // Update only the expiry column (the loaded model also carries computed Business Finance settings).
            \App\Models\Vehicle::query()->whereKey($model->id)->update([$column => $data['new_expiry']]);

            $cost = null;
            if (!empty($data['record_cost']) && $amount > 0) {
                $cost = VehicleMaintenance::create([
                    'vehicle_id' => $model->id,
                    'service_date' => $data['paid_date'],
                    'part_name' => "{$label} renewal",
                    'amount' => $amount,
                    'note' => 'Recorded from Business Finance',
                ]);
            }

            if (!empty($data['from_fund']) && $amount > 0) {
                $line = $reserves->summary(new Period(now()->year))->firstWhere('fund.key', $data['type']);
                $fromFund = min($amount, max(0, (float) ($line['current'] ?? 0)));
                if ($line && $fromFund > 0) {
                    $reserves->record([
                        'reserve_fund_id' => $line['fund']->id,
                        'type' => 'withdrawal',
                        'date' => $data['paid_date'],
                        'amount' => $fromFund,
                        'vehicle_id' => $model->id,
                        'vehicle_maintenance_id' => $cost?->id,
                        'note' => "{$label} renewal",
                    ], $request->user()?->id);
                }
            }
        });

        $message = "{$label} for {$model->plate_no} marked as renewed until " . \Carbon\Carbon::parse($data['new_expiry'])->format('d M Y') . '.';
        if (!empty($data['from_fund']) && $amount > 0 && $fromFund < $amount) {
            $message .= ' The savings fund only had LKR ' . number_format($fromFund) . ', so the rest came from business cash.';
        }

        return back()->with('success', $message);
    }

    public function updateSettings(Request $request, int $vehicle, BusinessVehicles $businessVehicles)
    {
        $model = $businessVehicles->find($vehicle) ?? abort(404);

        $data = $request->validate([
            'monthly_rent_target' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'insurance_premium' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'insurance_renewal_month' => ['required', 'integer', 'between:1,12'],
            'licence_annual_cost' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'licence_renewal_month' => ['required', 'integer', 'between:1,12'],
        ]);

        VehicleSetting::query()->updateOrCreate(['vehicle_id' => $model->id], $data);

        return back()->with('success', "Settings for {$model->plate_no} updated.");
    }
    /** Add a vehicle from the Vehicles list to Business Finance. */
    public function addVehicle(Request $request, BusinessVehicles $businessVehicles)
    {
        $data = $request->validate([
            'vehicle_id' => ['required', 'exists:vehicles,id'],
            'business_since' => ['required', 'date'],
            'monthly_rent_target' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'insurance_premium' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'insurance_renewal_month' => ['required', 'integer', 'between:1,12'],
            'licence_annual_cost' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'licence_renewal_month' => ['required', 'integer', 'between:1,12'],
        ]);

        $vehicle = \App\Models\Vehicle::query()->findOrFail($data['vehicle_id']);
        if (BusinessVehicles::isExcludedPlate($vehicle->plate_no)) {
            return back()->withErrors(['vehicle_id' => 'This vehicle can never be part of Business Finance.']);
        }
        if (in_array($vehicle->id, $businessVehicles->ids(), true)) {
            return back()->withErrors(['vehicle_id' => 'This vehicle is already in Business Finance.']);
        }

        VehicleSetting::query()->updateOrCreate(['vehicle_id' => $vehicle->id], [
            'monthly_rent_target' => $data['monthly_rent_target'],
            'insurance_premium' => $data['insurance_premium'],
            'insurance_renewal_month' => $data['insurance_renewal_month'],
            'licence_annual_cost' => $data['licence_annual_cost'],
            'licence_renewal_month' => $data['licence_renewal_month'],
            'added_manually' => true,
            'business_since' => \Carbon\Carbon::parse($data['business_since'])->startOfMonth()->toDateString(),
        ]);

        return back()->with('success', "{$vehicle->plate_no} added to Business Finance.");
    }

    /** Remove a vehicle that was added from the page (the original three stay). */
    public function removeVehicle(int $vehicle, BusinessVehicles $businessVehicles)
    {
        $model = $businessVehicles->find($vehicle) ?? abort(404);
        if ($model->bf_settings['configured']) {
            return back()->with('error', "{$model->plate_no} is one of the original business vehicles and cannot be removed here.");
        }

        VehicleSetting::query()->where('vehicle_id', $model->id)->update(['added_manually' => false]);

        return back()->with('success', "{$model->plate_no} removed from Business Finance. Its records are kept.");
    }
}
