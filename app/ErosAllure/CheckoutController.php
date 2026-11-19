<?php

namespace App\ErosAllure;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;
use Webkul\Checkout\Facades\Cart;
use Webkul\Payment\Facades\Payment;
use Webkul\Shop\Http\Controllers\API\OnepageController;
use Webkul\Shop\Http\Requests\CartAddressRequest;
use Webkul\Shop\Http\Resources\CartResource;

class CheckoutController extends OnepageController
{
    /**
     * Save the validated address and advance past the choices this cart can resolve.
     */
    public function proceed(CartAddressRequest $request): JsonResponse|JsonResource
    {
        $address = parent::storeAddress($request);
        $result = $address->resolve($request);

        if ($result['redirect']) {
            return $address;
        }

        $options = $result['data'];

        if (isset($options['shippingMethods'])) {
            $groups = $options['shippingMethods'];
            $rates = collect($groups)->flatMap(fn ($group) => $group['rates'])->values();
            $rate = $rates->count() === 1 ? $rates->first() : null;

            if (
                data_get($rate, 'method') !== 'free_free'
                || (float) data_get($rate, 'base_price', -1) !== 0.0
                || ! Cart::saveShippingMethod('free_free')
            ) {
                return response()->json([
                    'step' => 'shipping',
                    'shipping_methods' => $groups,
                    'cart' => new CartResource(Cart::getCart()),
                ]);
            }

            Cart::collectTotals();
            $options = Payment::getSupportedPaymentMethods();
        }

        return $this->paymentStep($options['payment_methods']);
    }

    /**
     * Save a manually selected rate and resolve payment against the updated cart.
     */
    public function shipping(): JsonResponse|JsonResource
    {
        if (Cart::requiresSignInToCheckout()) {
            return $this->redirectToSignIn();
        }

        if (! Cart::getCart()?->shipping_address) {
            return response()->json(['redirect_url' => route('shop.checkout.cart.index')], 403);
        }

        $response = parent::storeShippingMethod();

        if (! $response->isSuccessful()) {
            return $response;
        }

        return $this->paymentStep($response->getData(true)['payment_methods']);
    }

    /**
     * Offer the supported gateways or save the sole gateway before showing its actions.
     */
    protected function paymentStep(array $methods): JsonResponse
    {
        $step = 'payment';

        if (count($methods) === 1 && Cart::savePaymentMethod($methods[0])) {
            Cart::collectTotals();
            $step = 'review';
        }

        return response()->json([
            'step' => $step,
            'payment_methods' => $methods,
            'cart' => new CartResource(Cart::getCart()),
        ]);
    }
}
