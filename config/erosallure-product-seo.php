<?php

return [
    // Set these only when the published terms apply to all reviewed items on the US storefront.
    'terms' => [
        'handling_min' => env('EROSALLURE_US_HANDLING_MIN_DAYS'),
        'handling_max' => env('EROSALLURE_US_HANDLING_MAX_DAYS'),
        'transit_min' => env('EROSALLURE_US_TRANSIT_MIN_DAYS'),
        'transit_max' => env('EROSALLURE_US_TRANSIT_MAX_DAYS'),
        'return_days' => env('EROSALLURE_US_RETURN_DAYS'),
    ],

    // Match a reviewed parent SKU and its current URL key together. Options may have different prices.
    'products' => [
        'AE-2251832779688039' => [
            'url_key' => 'leten-av-magic-wand-vibrator-6-speed-usb-rechargeable-2251832779688039',
            'name' => 'Leten AV rechargeable wand vibrator',
            'description' => 'Compare the Leten AV wand models and packaging options. Check the selected version for the controls and accessories included.',
        ],
        'AE-3256812464386419' => [
            'url_key' => 'weighted-eye-mask-for-sleeping-with-ear-cover-3d-blackout-blindfo-3256812464386419',
            'name' => 'Weighted eye mask with ear covers',
            'description' => 'A weighted eye mask with a contoured shape and ear covers. Review the photos and material details to see how the design fits together.',
        ],
        'AE-3256805343977207' => [
            'url_key' => '10-12pcs-sleep-eye-mask-shade-cover-blindfold-night-sleeping-trav-3256805343977207',
            'name' => 'Travel eye masks in multipacks',
            'description' => 'Compare packs of 10 or 12 travel eye masks. Choose your pack size and check the listed material and design before ordering.',
        ],
    ],
];
