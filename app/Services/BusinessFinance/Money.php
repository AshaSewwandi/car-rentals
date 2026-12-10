<?php

namespace App\Services\BusinessFinance;

/** Display-only formatting. Values are kept at full precision until here. */
final class Money
{
    public static function lkr(float|int|string|null $value, bool $prefix = true): string
    {
        $v = round((float) $value, 2);
        $formatted = number_format(abs($v), 2);

        return ($v < 0 ? '−' : '') . ($prefix ? 'LKR ' : '') . $formatted;
    }

    /** Whole rupees for headline figures, e.g. "−7,400". */
    public static function whole(float|int|string|null $value): string
    {
        $v = round((float) $value);

        return ($v < 0 ? "−" : "") . number_format(abs($v));
    }

    public static function signClass(float|int|string|null $value): string
    {
        $v = round((float) $value, 2);

        return $v > 0 ? 'bf-pos' : ($v < 0 ? 'bf-neg' : '');
    }
}
