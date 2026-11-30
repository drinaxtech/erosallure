<?php

return [
    // Enable only when the origin accepts this header exclusively from a trusted edge
    // which strips any client-supplied copy. Empty means region is not verified.
    'trusted_country_header' => env('ANALYTICS_PRO_GOOGLE_TRUSTED_COUNTRY_HEADER', ''),
];
