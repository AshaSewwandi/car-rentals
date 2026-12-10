<?php

namespace App\Services\BusinessFinance;

use App\Models\BusinessFinance\ReserveFund;
use App\Models\BusinessFinance\ReserveMovement;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Reserve funds are set-aside cash, not expenses.
 *
 *   closing = opening + contributions + transfers in - withdrawals - transfers out
 *
 * Nothing here feeds the Cash View or Management P&L.
 */
class ReserveBalanceService
{
    /** Creates the five standard funds (opening balance 0) if they do not exist yet. */
    public function funds(): Collection
    {
        foreach (config('business_finance.reserve_funds', []) as $key => $name) {
            ReserveFund::query()->firstOrCreate(['key' => $key], ['name' => $name, 'opening_balance' => 0]);
        }

        $order = array_flip(array_keys(config('business_finance.reserve_funds', [])));

        return ReserveFund::query()->get()->sortBy(fn ($f) => $order[$f->key] ?? 99)->values();
    }

    /** Per-fund roll-forward for the period, plus balance as of today. */
    public function summary(Period $period): Collection
    {
        $funds = $this->funds();
        $start = $period->start()->toDateString();
        $end = $period->end()->toDateString();
        $today = now()->toDateString();

        $movements = ReserveMovement::query()
            ->whereIn('reserve_fund_id', $funds->pluck('id'))
            ->get()
            ->groupBy('reserve_fund_id');

        return $funds->map(function (ReserveFund $fund) use ($movements, $start, $end, $today) {
            $rows = $movements->get($fund->id, collect());
            $before = $rows->filter(fn ($m) => $m->date->toDateString() < $start);
            $within = $rows->filter(fn ($m) => $m->date->toDateString() >= $start && $m->date->toDateString() <= $end);

            $sumType = fn (Collection $set, string $type) => (float) $set->where('type', $type)->sum('amount');

            $opening = (float) $fund->opening_balance + $before->sum(fn ($m) => $m->signedAmount());
            $line = [
                'fund' => $fund,
                'opening' => $opening,
                'contributions' => $sumType($within, 'contribution'),
                'withdrawals' => $sumType($within, 'withdrawal'),
                'transfers_in' => $sumType($within, 'transfer_in'),
                'transfers_out' => $sumType($within, 'transfer_out'),
            ];
            $line['closing'] = $opening + $line['contributions'] + $line['transfers_in'] - $line['withdrawals'] - $line['transfers_out'];
            $line['current'] = (float) $fund->opening_balance
                + $rows->filter(fn ($m) => $m->date->toDateString() <= $today)->sum(fn ($m) => $m->signedAmount());
            $line['low'] = $fund->low_balance_threshold !== null && $line['current'] < (float) $fund->low_balance_threshold;

            return $line;
        });
    }

    /**
     * Records a movement. A transfer writes a matching transfer_out / transfer_in
     * pair in one transaction.
     */
    public function record(array $data, ?int $userId): void
    {
        DB::transaction(function () use ($data, $userId) {
            $base = [
                'date' => $data['date'],
                'amount' => $data['amount'],
                'vehicle_id' => $data['vehicle_id'] ?? null,
                'note' => $data['note'] ?? null,
                'created_by' => $userId,
            ];

            if ($data['type'] === 'transfer') {
                $group = (string) Str::uuid();
                ReserveMovement::create($base + ['reserve_fund_id' => $data['reserve_fund_id'], 'type' => 'transfer_out', 'transfer_group' => $group]);
                ReserveMovement::create($base + ['reserve_fund_id' => $data['to_fund_id'], 'type' => 'transfer_in', 'transfer_group' => $group]);

                return;
            }

            ReserveMovement::create($base + [
                'reserve_fund_id' => $data['reserve_fund_id'],
                'type' => $data['type'],
                'vehicle_maintenance_id' => $data['type'] === 'withdrawal' ? ($data['vehicle_maintenance_id'] ?? null) : null,
            ]);
        });
    }

    /** Deleting one side of a transfer deletes both sides. */
    public function delete(ReserveMovement $movement): void
    {
        DB::transaction(function () use ($movement) {
            if ($movement->transfer_group) {
                ReserveMovement::query()->where('transfer_group', $movement->transfer_group)->delete();
            } else {
                $movement->delete();
            }
        });
    }
}
