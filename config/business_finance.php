<?php

/*
|--------------------------------------------------------------------------
| R&A Business Finance
|--------------------------------------------------------------------------
|
| Only the vehicles listed under "vehicles" are part of Business Finance.
| Plates are matched ignoring spaces, hyphens and case, so "CAK 8043" in the
| vehicles table matches "CAK-8043" here. Every other vehicle (including the
| personal Aqua) is excluded by default; "excluded_plates" is an extra guard.
|
| These values are the starting defaults. Per-vehicle values can be changed
| on the Insurance & Licence page and are then stored in bf_vehicle_settings.
|
*/

return [
    'vehicles' => [
        'CAK-8043' => [
            'monthly_rent_target' => 60000,
            'insurance_premium' => 55000,
            'insurance_renewal_month' => 1,  // January
            'licence_annual_cost' => 5000,
            'licence_renewal_month' => 9,    // September
        ],
        'CAK-9792' => [
            'monthly_rent_target' => 60000,
            'insurance_premium' => 44000,
            'insurance_renewal_month' => 7,  // July
            'licence_annual_cost' => 5000,
            'licence_renewal_month' => 9,
        ],
        'CAK-9010' => [
            'monthly_rent_target' => 60000,
            'insurance_premium' => 53000,
            'insurance_renewal_month' => 11, // November
            'licence_annual_cost' => 5000,
            'licence_renewal_month' => 9,
        ],
    ],

    // Never part of Business Finance, even if added to "vehicles" by mistake.
    'excluded_plates' => [
        'CAV-3227', // personal Aqua
    ],

    // Expense categories shown in Business Finance. Insurance and licence are
    // handled by monthly allocation in Management P&L (never as operating expenses).
    'expense_categories' => [
        'repairs' => 'Repairs',
        'service' => 'Service',
        'tyres' => 'Tyres',
        'battery' => 'Battery',
        'mechanical' => 'Mechanical',
        'other' => 'Other',
        'insurance' => 'Insurance',
        'licence' => 'Licence',
    ],

    'reserve_funds' => [
        'insurance' => 'Insurance reserve',
        'licence' => 'Licence reserve',
        'repairs' => 'Repairs & maintenance reserve',
        'emergency' => 'Business emergency reserve',
        'growth' => 'Business growth fund',
    ],

    // Alert windows (days).
    'renewal_alert_days' => 45,
    'service_alert_days' => 30,

    // Services follow the DAGPS KM Logs page: its service marks, and each car's
    // maintenance km interval (5,000 km when not set). Only when there are no km
    // logs since the last service is the next one estimated by date instead.
    'service_fallback_months' => 3,
];
