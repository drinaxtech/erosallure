<?php
return [
    'gtm' => ['label'=>'Google Tag Manager', 'fields'=>['container_id'=>'GTM Container ID'], 'secret'=>null],
    'ga4' => ['label'=>'Google Analytics 4', 'fields'=>['measurement_id'=>'Measurement ID', 'property_id'=>'Property ID'], 'secret'=>'Measurement Protocol secret'],
    'google_ads' => ['label'=>'Google Ads', 'fields'=>['conversion_id'=>'Conversion ID', 'purchase_label'=>'Purchase conversion label'], 'secret'=>null],
    'meta' => ['label'=>'Meta Pixel & CAPI', 'fields'=>['pixel_id'=>'Pixel / dataset ID', 'api_version'=>'Graph API version', 'test_event_code'=>'Test event code'], 'secret'=>'CAPI access token'],
    'tiktok' => ['label'=>'TikTok Pixel', 'fields'=>['pixel_id'=>'Pixel ID'], 'secret'=>'Events API access token'],
    'snapchat' => ['label'=>'Snapchat Pixel', 'fields'=>['pixel_id'=>'Pixel ID'], 'secret'=>'Conversions API token'],
    'pinterest' => ['label'=>'Pinterest Tag', 'fields'=>['pixel_id'=>'Tag ID', 'account_id'=>'Ad account ID'], 'secret'=>'Conversions API token'],
    'reddit' => ['label'=>'Reddit Pixel', 'fields'=>['pixel_id'=>'Pixel ID', 'account_id'=>'Ad account ID'], 'secret'=>'Conversions API token'],
    'x' => ['label'=>'X Pixel', 'fields'=>['pixel_id'=>'Pixel ID', 'purchase_id'=>'Purchase event ID', 'cart_id'=>'Add to cart event ID', 'payment_id'=>'Payment event ID'], 'secret'=>'API token'],
];
