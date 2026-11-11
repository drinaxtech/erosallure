<?php

namespace App\ErosAllure;

use Illuminate\Validation\ValidationException;

class Delivery
{
    /**
     * Recheck saved and administrator-entered shipping addresses before order creation.
     */
    public function validate(array $data): void
    {
        if (
            isset($data['shipping_address'])
            && strtoupper((string) ($data['shipping_address']['country'] ?? '')) !== 'US'
        ) {
            throw ValidationException::withMessages(['shipping.country' => trans('erosallure.us-delivery-only')]);
        }
    }
}
