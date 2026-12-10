<?php

namespace App\Models\BusinessFinance;

use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VehicleSetting extends Model
{
    protected $table = 'bf_vehicle_settings';

    protected $fillable = [
        'vehicle_id',
        'monthly_rent_target',
        'insurance_premium',
        'insurance_renewal_month',
        'licence_annual_cost',
        'licence_renewal_month',
        'added_manually',
        'business_since',
    ];

    protected $casts = [
        'monthly_rent_target' => 'decimal:2',
        'insurance_premium' => 'decimal:2',
        'licence_annual_cost' => 'decimal:2',
        'insurance_renewal_month' => 'integer',
        'licence_renewal_month' => 'integer',
        'added_manually' => 'boolean',
        'business_since' => 'date',
    ];

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }
}
