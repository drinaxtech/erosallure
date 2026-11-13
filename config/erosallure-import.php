<?php

return [
    'formula' => '(cost + shipping) * rate * 2',
    'rounding' => 'cent',
    'cloudflare_account' => env('EROSALLURE_CLOUDFLARE_ACCOUNT', ''),
    'cloudflare_key' => env('EROSALLURE_CLOUDFLARE_KEY', ''),
    'cloudflare_model' => '@cf/meta/llama-3.3-70b-instruct-fp8-fast',
    'groq_key' => env('EROSALLURE_GROQ_KEY', ''),
    'groq_model' => 'openai/gpt-oss-20b',
];
