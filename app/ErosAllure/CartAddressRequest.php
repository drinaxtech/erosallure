<?php

namespace App\ErosAllure;

use Webkul\Checkout\Facades\Cart;

class CartAddressRequest extends \Webkul\Shop\Http\Requests\CartAddressRequest
{
    /**
     * Restrict delivery addresses to the United States while retaining foreign billing addresses.
     */
    public function rules(): array
    {
        $rules = parent::rules();
        $field = $this->boolean('billing.use_for_shipping') ? 'billing.country' : 'shipping.country';

        if (Cart::getCart()?->haveStockableItems()) {
            $rules[$field] = ['required', 'in:US'];
        }

        return $rules;
    }

    /**
     * Explain the delivery restriction beside the relevant address control.
     */
    public function messages(): array
    {
        return array_merge(parent::messages(), [
            'shipping.country.in' => trans('erosallure.us-delivery-only'),
            'billing.country.in' => trans('erosallure.us-delivery-only'),
        ]);
    }
}
