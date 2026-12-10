<?php

namespace App\Services\BusinessFinance;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/** A reporting period: a full year, one month of a year, or a range of months. */
final class Period
{
    private ?string $fromYm = null;
    private ?string $toYm = null;

    public readonly ?int $month;

    public function __construct(public readonly int $year, ?int $month = null)
    {
        $this->month = $month ?: null;
    }

    public static function fromRequest(Request $request): self
    {
        $data = $request->validate([
            'year' => ['nullable', 'integer', 'min:2000', 'max:2100'],
            'month' => ['nullable', 'integer', 'min:1', 'max:12'],
        ]);

        $year = (int) ($data['year'] ?? now()->year);
        // "All Year" is month=""; no month parameter at all defaults to the current month.
        $month = $request->has('month')
            ? ($data['month'] ?? null)
            : ($year === now()->year ? now()->month : null);

        // An empty month ("All Year") must stay null: (int) '' would be 0,
        // which Carbon reads as December of the previous year.
        return new self($year, $month !== null && $month !== '' ? (int) $month : null);
    }

    /** A range of months, inclusive, e.g. between('2026-12', '2027-03'). */
    public static function between(string $fromYm, string $toYm): self
    {
        $period = new self((int) substr($toYm, 0, 4));
        $period->fromYm = $fromYm;
        $period->toYm = max($fromYm, $toYm);

        return $period;
    }

    /** The 12 full months before the current month. */
    public static function lastTwelveMonths(): self
    {
        $end = CarbonImmutable::today()->startOfMonth()->subMonth();
        $period = new self($end->year);
        $period->fromYm = $end->subMonths(11)->format('Y-m');
        $period->toYm = $end->format('Y-m');

        return $period;
    }

    public function start(): CarbonImmutable
    {
        if ($this->fromYm) {
            return CarbonImmutable::createFromFormat('!Y-m', $this->fromYm);
        }

        return CarbonImmutable::create($this->year, $this->month ?? 1, 1)->startOfDay();
    }

    public function end(): CarbonImmutable
    {
        if ($this->toYm) {
            return CarbonImmutable::createFromFormat('!Y-m', $this->toYm)->endOfMonth();
        }

        return $this->month ? $this->start()->endOfMonth() : $this->start()->endOfYear();
    }

    /** @return string[] Y-m keys in the period */
    public function months(): array
    {
        if ($this->fromYm) {
            $months = [];
            for ($m = $this->start(); $m->format('Y-m') <= $this->toYm; $m = $m->addMonth()) {
                $months[] = $m->format('Y-m');
            }

            return $months;
        }

        if ($this->month) {
            return [sprintf('%04d-%02d', $this->year, $this->month)];
        }

        return array_map(fn ($m) => sprintf('%04d-%02d', $this->year, $m), range(1, 12));
    }

    /** Months that have started (targets and allocations are not counted for future months). */
    public function isElapsed(string $ym): bool
    {
        return $ym <= now()->format('Y-m');
    }

    public function label(): string
    {
        if ($this->fromYm) {
            return $this->start()->format('M Y') . ' – ' . $this->end()->format('M Y');
        }

        return $this->month ? $this->start()->format('F Y') : 'Year ' . $this->year;
    }
}
