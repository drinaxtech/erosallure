<?php

return [
    // Set only when a trusted reverse proxy supplies and overwrites this header and direct
    // origin access is blocked. Missing or unknown country fails closed.
    'trusted_country_header' => env('ANALYTICS_PRO_TRUSTED_COUNTRY_HEADER', ''),
];
