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

    protected $fillable = ['date', 'amount', 'source', 'reserve_fund_id', 'reserve_movement_id', 'purpose', 'note', 'created_by'];

    protected $casts = [
        'date' => 'date',
        'amount' => 'decimal:2',
    ];

    public function fund(): BelongsTo
    {
        return $this->belongsTo(ReserveFund::class, 'reserve_fund_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
