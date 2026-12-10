<?php

namespace App\Models\BusinessFinance;

use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleMaintenance;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A movement of money into or out of a reserve fund.
 * Reserve movements are never expenses and never enter either P&L view.
 */
class ReserveMovement extends Model
{
    public const TYPES = [
        'contribution' => 'Contribution',
        'withdrawal' => 'Withdrawal / payment',
        'transfer_in' => 'Transfer in',
        'transfer_out' => 'Transfer out',
    ];

    public const INFLOWS = ['contribution', 'transfer_in'];

    protected $table = 'bf_reserve_movements';

    protected $fillable = [
        'reserve_fund_id',
        'date',
        'type',
        'amount',
        'vehicle_id',
        'vehicle_maintenance_id',
        'transfer_group',
        'note',
        'created_by',
    ];

    protected $casts = [
        'date' => 'date',
        'amount' => 'decimal:2',
    ];

    public function fund(): BelongsTo
    {
        return $this->belongsTo(ReserveFund::class, 'reserve_fund_id');
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function maintenance(): BelongsTo
    {
        return $this->belongsTo(VehicleMaintenance::class, 'vehicle_maintenance_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function signedAmount(): float
    {
        return in_array($this->type, self::INFLOWS, true) ? (float) $this->amount : -(float) $this->amount;
    }
}
