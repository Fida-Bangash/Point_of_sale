<?php

return [

    /*
    | The product's name and logo, shown in the app (header, sign-in, window title).
    | APP_NAME stays as it is: the desktop app keeps its data in a folder named after it.
    */
    'brand' => env('POS_BRAND', 'SmartBiz'),

    /*
    |--------------------------------------------------------------------------
    | Held bills
    |--------------------------------------------------------------------------
    | A held bill is a cart that was paused and can be finished later.
    | max      : most held bills one user may keep at the same time
    | ttl_days : a held bill is deleted automatically after this many days
    */
    'held_bills' => [
        'max'      => (int) env('POS_HELD_MAX', 20),
        'ttl_days' => (int) env('POS_HELD_TTL_DAYS', 3),
    ],

    /*
    | Require an open day (cash drawer) before any sale, cash refund or cash payment.
    | Without it, cash taken while no day is open would never appear in a day report.
    */
    'require_open_day' => (bool) env('POS_REQUIRE_OPEN_DAY', true),

    'returns' => [
        'window_days' => (int) env('POS_RETURN_WINDOW_DAYS', 0),
    ],

    'quotations' => [
        // Default validity of a new quotation, in days
        'valid_days' => (int) env('POS_QUOTATION_VALID_DAYS', 30),
    ],

];