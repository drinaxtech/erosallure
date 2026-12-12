<?php

return [
    // Set only verified public copy, and a clean sales start date after the last test order.
    'delivery_window' => env('EROSALLURE_US_DELIVERY_WINDOW'),
    'newsletter_offer' => env('EROSALLURE_NEWSLETTER_OFFER'),
    'verified_sales_from' => env('EROSALLURE_VERIFIED_SALES_FROM'),

    // The display name and original media filename were reviewed together against each store listing.
    'products' => [
        'AE-3256811822382157' => ['2-in-1 Rose Thrusting & Clit Sucker', '22cb47b97e9a287f6ad314e0b0792b2e.webp'],
        'AE-3256812663095244' => ['Dual-Ended Magic Wand G-Spot Vibrator', 'gemini-generated-image-baztgnbaztgnbazt.webp'],
        'AE-3256809790247443' => ['Powerful Large Magic Wand Vibrator', 'gemini-generated-image-rh310krh310krh31.webp'],
        
        'AE-3256807303700323' => ['Powerful Magic Wand Clitoral Massager', 'gemini-generated-image-2vo5rt2vo5rt2vo5.webp'],
        //'AE-3256812587646953' => ['Black wand massager', 'erosallure-3256812587646953-1.webp'],
       
        //'AE-3256812470343942' => ['Blue wand massager', '41f62c9cda269bc4c3c9b0dc58de59d6.avif'],
    ],
];
