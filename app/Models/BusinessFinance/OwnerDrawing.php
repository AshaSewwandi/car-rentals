<?php

namespace App\Models\BusinessFinance;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Money taken out of the business for personal use.
 * Reduces business cash; never a business expense, so profit is unaffected.
 */
class OwnerDrawing extends Model
{
    protected $table = 'bf_owner_drawings';

    protected $fillable = ['date', 'amount', 'source', 'reserve_fund_id', 'reserve_movement_id', 'purpose', 'to_repay', 'note', 'created_by'];

    protected $casts = [
        'date' => 'date',
        'amount' => 'decimal:2',
        'to_repay' => 'boolean',
    ];

    public function repayments(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(OwnerRepayment::class, 'owner_drawing_id');
    }

    /** Amount put back against this withdrawal so far. */
    public function repaid(): float
    {
        return (float) $this->repayments->sum('amount');
    }

    /** Still to put back (0 unless it was marked as a loan). */
    public function outstanding(): float
    {
        return $this->to_repay ? max(0, (float) $this->amount - $this->repaid()) : 0.0;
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
