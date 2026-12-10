<?php

namespace App\Models\BusinessFinance;

use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A plan to buy a vehicle: save the down payment, then pay the finance from rent. */
class VehiclePlan extends Model
{
    protected $table = 'bf_vehicle_plans';

    protected $fillable = [
        'name',
        'vehicle_price',
        'down_payment',
        'monthly_installment',
        'installment_months',
        'expected_monthly_rent',
        'expected_monthly_running_cost',
        'insurance_premium',
        'licence_annual_cost',
        'status',
        'vehicle_id',
        'finance_start_date',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'vehicle_price' => 'decimal:2',
        'down_payment' => 'decimal:2',
        'monthly_installment' => 'decimal:2',
        'installment_months' => 'integer',
        'expected_monthly_rent' => 'decimal:2',
        'expected_monthly_running_cost' => 'decimal:2',
        'insurance_premium' => 'decimal:2',
        'licence_annual_cost' => 'decimal:2',
        'finance_start_date' => 'date',
    ];

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(FinancePayment::class, 'vehicle_plan_id')->orderByDesc('date');
    }

    public function financedAmount(): float
    {
        return max(0, (float) $this->vehicle_price - (float) $this->down_payment);
    }

    public function totalRepayable(): float
    {
        return (float) $this->monthly_installment * (int) $this->installment_months;
    }

    /** Finance charge = everything repaid above the amount borrowed. */
    public function totalInterest(): float
    {
        return max(0, $this->totalRepayable() - $this->financedAmount());
    }

    /**
     * Interest share of one installment, spread evenly (flat) across the term.
     * The rest of the installment repays the loan and is not an expense.
     */
    public function interestPerInstallment(): float
    {
        return (int) $this->installment_months > 0 ? $this->totalInterest() / (int) $this->installment_months : 0.0;
    }
}
