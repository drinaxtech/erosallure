<?php

return [
    'expected_daily_orders' => 4,
    'daily_ad_budget_usd' => 25.00,
    'desired_net_profit_usd' => (float) env('EROSALLURE_IMPORT_G_USD', 5.00),
    'paypal_percent' => 0.0349,
    'paypal_fixed_usd' => 0.49,
    'extra_usd' => 5.00,
    'minimum_markup' => 2.5,
    'inventory_quantity' => 2000,
    'media_disk' => 'public',
    'import_channel' => env('EROSALLURE_IMPORT_CHANNEL', 'default'),
    'import_locale' => env('EROSALLURE_IMPORT_LOCALE', 'en'),
    'import_inventory_source' => env('EROSALLURE_IMPORT_INVENTORY_SOURCE', ''),
    'media_required' => true,
];
