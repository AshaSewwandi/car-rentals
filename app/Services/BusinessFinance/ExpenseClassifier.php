<?php

namespace App\Services\BusinessFinance;

/**
 * Maps a vehicle_maintenances row to a Business Finance category from its
 * description (part_name). The existing table has no category column, so this
 * is keyword based. Order matters: the first match wins.
 */
class ExpenseClassifier
{
    private const RULES = [
        'insurance' => '/insurance/i',
        'licence' => '/licen[cs]e/i',
        'tyres' => '/\b(tyre|tire)s?\b|alignment|alighnment/i',
        'battery' => '/battery/i',
        'service' => '/service|oil change/i',
        'other' => '/\bgps\b|\bsim\b|reload|wash/i',
    ];

    public static function classify(?string $description): string
    {
        foreach (self::RULES as $category => $pattern) {
            if (preg_match($pattern, (string) $description)) {
                return $category;
            }
        }

        return 'repairs';
    }

    /** Insurance and licence are covered by monthly allocations in Management P&L. */
    public static function isAllocated(string $category): bool
    {
        return in_array($category, ['insurance', 'licence'], true);
    }
}
