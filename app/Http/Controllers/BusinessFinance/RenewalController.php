<?php

namespace App\Http\Controllers\BusinessFinance;

use App\Http\Controllers\Controller;
use App\Models\BusinessFinance\VehicleSetting;
use App\Models\VehicleMaintenance;
use App\Services\BusinessFinance\BusinessVehicles;
use App\Services\BusinessFinance\DashboardService;
use App\Services\BusinessFinance\ExpenseClassifier;
use Illuminate\Http\Request;

class RenewalController extends Controller
{
    public function index(BusinessVehicles $businessVehicles, DashboardService $dashboard)
    {
        $vehicles = $businessVehicles->all();

        $history = VehicleMaintenance::query()
            ->with('vehicle')
            ->whereIn('vehicle_id', $vehicles->pluck('id')->all() ?: [0])
            ->orderByDesc('service_date')
            ->get()
            ->map(fn ($e) => $e->setAttribute('bf_category', ExpenseClassifier::classify($e->part_name)))
            ->filter(fn ($e) => ExpenseClassifier::isAllocated($e->bf_category))
            ->values();

        return view('business-finance.renewals.index', [
            'vehicles' => $vehicles,
            'history' => $history,
            'forecast' => $dashboard->renewalForecast(),
            'candidates' => $businessVehicles->candidates(),
        ]);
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
