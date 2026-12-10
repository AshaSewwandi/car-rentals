<?php

namespace App\Models\BusinessFinance;

use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An installment actually paid to the leasing/finance company. */
class FinancePayment extends Model
{
    protected $table = 'bf_finance_payments';

    protected $fillable = ['vehicle_plan_id', 'vehicle_id', 'date', 'amount', 'note', 'created_by'];

    protected $casts = [
        'date' => 'date',
        'amount' => 'decimal:2',
    ];

    public function plan(): BelongsTo
    {
        return $this->belongsTo(VehiclePlan::class, 'vehicle_plan_id');
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }
}
