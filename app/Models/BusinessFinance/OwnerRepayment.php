<?php

namespace App\Models\BusinessFinance;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Money the owner puts back into the business after a personal withdrawal.
 * Raises business cash; never business income, so profit is unaffected.
 */
class OwnerRepayment extends Model
{
    protected $table = 'bf_owner_repayments';

    protected $fillable = ['owner_drawing_id', 'date', 'amount', 'destination', 'reserve_fund_id', 'reserve_movement_id', 'note', 'created_by'];

    protected $casts = [
        'date' => 'date',
        'amount' => 'decimal:2',
    ];

    public function drawing(): BelongsTo
    {
        return $this->belongsTo(OwnerDrawing::class, 'owner_drawing_id');
    }

    public function fund(): BelongsTo
    {
        return $this->belongsTo(ReserveFund::class, 'reserve_fund_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
