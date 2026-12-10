<?php

namespace App\Models\BusinessFinance;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ReserveFund extends Model
{
    protected $table = 'bf_reserve_funds';

    protected $fillable = [
        'key',
        'name',
        'opening_balance',
        'opening_date',
        'monthly_target',
        'low_balance_threshold',
    ];

    protected $casts = [
        'opening_balance' => 'decimal:2',
        'opening_date' => 'date',
        'monthly_target' => 'decimal:2',
        'low_balance_threshold' => 'decimal:2',
    ];

    public function movements(): HasMany
    {
        return $this->hasMany(ReserveMovement::class, 'reserve_fund_id');
    }
}
