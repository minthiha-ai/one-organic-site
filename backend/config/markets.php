<?php

/*
 * Both values are read only when market rows are created (migration, seeder,
 * markets:fill-placeholders). After that the database is the source of truth:
 * edit markets and prices in the admin.
 */
return [
    // HKD per 1 THB, used for the placeholder Hong Kong prices. No default on
    // purpose: without it the HK rows have no price and are unavailable.
    'placeholder_thb_to_hkd' => env('PLACEHOLDER_THB_TO_HKD'),

    'hk_active' => (bool) env('MARKET_HK_ACTIVE', false),
];
