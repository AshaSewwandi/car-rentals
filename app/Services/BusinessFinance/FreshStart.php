<?php

namespace App\Services\BusinessFinance;

use App\Models\AppSetting;
use Carbon\CarbonImmutable;

/**
 * The date the business is managed "fresh" from, and the cash it started with.
 *
 * From this date, Business Finance only counts new money in and out. Records
 * before it are kept and shown as history, never mixed into the new figures.
 * Stored in app_settings; nothing is set until the owner chooses a date.
 */
class FreshStart
{
    public const DATE_KEY = 'business_finance.start_date';
    public const CASH_KEY = 'business_finance.opening_cash';

    public static function date(): ?CarbonImmutable
    {
        $value = AppSetting::getValue(self::DATE_KEY);

        return $value ? CarbonImmutable::parse($value)->startOfDay() : null;
    }

    public static function openingCash(): float
    {
        return (float) AppSetting::getValue(self::CASH_KEY, '0');
    }

    public static function set(string $date, float $openingCash): void
    {
        AppSetting::setValue(self::DATE_KEY, CarbonImmutable::parse($date)->toDateString());
        AppSetting::setValue(self::CASH_KEY, (string) round($openingCash, 2));
    }

    public static function clear(): void
    {
        AppSetting::setValue(self::DATE_KEY, null);
        AppSetting::setValue(self::CASH_KEY, null);
    }

    /** True when the whole period ends before the fresh start: show it as history. */
    public static function isHistory(Period $period): bool
    {
        $start = self::date();

        return $start !== null && $period->end()->lessThan($start);
    }
}
