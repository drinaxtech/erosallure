<?php

use Webkul\Checkout\Models\CartAddress;

use function Pest\Laravel\postJson;

/**
 * Limit this test cart to the specified carriers and gateways.
 */
function mobileCheckoutOptions(array $shipping, array $payments): void
{
    $settings = ['sales.checkout.shopping_cart.allow_guest_checkout' => '1'];

    foreach (config('carriers') as $code => $carrier) {
        $settings["sales.carriers.$code.active"] = in_array($code, $shipping, true) ? '1' : '0';
    }

    foreach (config('payment_methods') as $code => $payment) {
        $settings["sales.payment_methods.$code.active"] = in_array($code, $payments, true) ? '1' : '0';
    }

    test()->setConfig($settings);
}

// ==== Address And Automatic Selections ====

it('confirms free shipping and the sole gateway in the address response without placing an order', function (bool $signedIn) {
    mobileCheckoutOptions(['free'], ['paypal_smart_button']);

    if ($signedIn) {
        $this->loginAsCustomer();
    }

    $id = $this->addProductToCart($this->createSimpleProduct()->id)->json('data.id');
    $address = ['billing' => $this->storefrontAddress(['use_for_shipping' => true])];

    foreach ([1, 2] as $submission) {
        postJson(route('shop.erosallure.checkout.proceed'), $address)->assertOk()
            ->assertJsonPath('step', 'review')
            ->assertJsonPath('cart.id', $id)
            ->assertJsonPath('cart.shipping_method', 'free_free')
            ->assertJsonPath('cart.payment_method', 'paypal_smart_button')
            ->assertJsonCount(1, 'payment_methods')
            ->assertJsonMissingPath('shipping_methods');
    }

    $this->assertDatabaseHas('cart_payment', ['cart_id' => $id, 'method' => 'paypal_smart_button']);
    $this->assertDatabaseMissing('orders', ['cart_id' => $id]);
})->with('shoppers');

it('asks for a gateway when both PayPal methods are available and retains the independent delivery address', function () {
    mobileCheckoutOptions(['free'], ['paypal_smart_button', 'paypal_standard']);
    $id = $this->addProductToCart($this->createSimpleProduct()->id)->json('data.id');

    postJson(route('shop.erosallure.checkout.proceed'), [
        'billing' => $this->storefrontAddress(['use_for_shipping' => false, 'country' => 'CA', 'state' => 'ON']),
        'shipping' => $this->storefrontAddress(['state' => 'AK']),
    ])->assertOk()
        ->assertJsonPath('step', 'payment')
        ->assertJsonPath('cart.shipping_method', 'free_free')
        ->assertJsonCount(2, 'payment_methods')
        ->assertJsonMissingPath('shipping_methods');

    $this->assertDatabaseHas('addresses', ['cart_id' => $id, 'address_type' => CartAddress::ADDRESS_TYPE_SHIPPING, 'state' => 'AK']);
    $this->assertDatabaseMissing('cart_payment', ['cart_id' => $id]);
});

it('keeps validation and delivery restrictions on the accelerated checkout', function () {
    mobileCheckoutOptions(['free'], ['paypal_smart_button']);
    $id = $this->addProductToCart($this->createSimpleProduct()->id)->json('data.id');

    postJson(route('shop.erosallure.checkout.proceed'), [
        'billing' => $this->storefrontAddress(['country' => 'CA', 'state' => 'ON', 'use_for_shipping' => true]),
    ])->assertUnprocessable()->assertJsonValidationErrorFor('billing.country');

    $this->assertDatabaseMissing('cart_payment', ['cart_id' => $id]);
});

it('advances a virtual cart straight to its supported payment action', function () {
    mobileCheckoutOptions([], ['moneytransfer']);
    $this->addProductToCart($this->createVirtualProduct()->id);

    postJson(route('shop.erosallure.checkout.proceed'), [
        'billing' => $this->storefrontAddress(['use_for_shipping' => false]),
    ])->assertOk()->assertJsonPath('step', 'review')
        ->assertJsonPath('cart.payment_method', 'moneytransfer')
        ->assertJsonPath('cart.shipping_method', null);
});

// ==== Manual And Unavailable Methods ====

it('applies the shortcut to the Buy Now cart identified by the visitor token', function () {
    mobileCheckoutOptions(['free'], ['moneytransfer']);
    $basket = $this->addProductToCart($this->createSimpleProduct()->id)->json('data.id');
    $buyNow = $this->addProductToCart($this->createSimpleProduct()->id, 1, ['is_buy_now' => 1])->json('data.id');

    postJson(route('shop.erosallure.checkout.proceed'), [
        'buy_now' => $this->buyNowToken($buyNow),
        'billing' => $this->storefrontAddress(['use_for_shipping' => true]),
    ])->assertOk()->assertJsonPath('step', 'review')->assertJsonPath('cart.id', $buyNow);

    $this->assertDatabaseHas('cart_payment', ['cart_id' => $buyNow, 'method' => 'moneytransfer']);
    $this->assertDatabaseMissing('cart_payment', ['cart_id' => $basket]);
});

it('preserves the sign-in redirect for products requiring an account', function () {
    mobileCheckoutOptions(['free'], ['paypal_smart_button']);
    $item = $this->createSimpleProduct(['guest_checkout' => ['boolean_value' => false]]);
    $id = $this->addProductToCart($item->id)->json('data.id');

    postJson(route('shop.erosallure.checkout.proceed'), [
        'billing' => $this->storefrontAddress(['use_for_shipping' => true]),
    ])->assertOk()->assertJsonPath('data.redirect_url', route('shop.customer.session.index'));

    $this->assertDatabaseMissing('cart_payment', ['cart_id' => $id]);
});

it('saves a manually selected rate before applying the only payment choice', function (array $carriers, int $count) {
    mobileCheckoutOptions($carriers, ['moneytransfer']);
    $this->setConfig('sales.carriers.flatrate.default_rate', '7.50');
    $this->addProductToCart($this->createSimpleProduct()->id);

    postJson(route('shop.erosallure.checkout.proceed'), [
        'billing' => $this->storefrontAddress(['use_for_shipping' => true]),
    ])->assertOk()->assertJsonPath('step', 'shipping')
        ->assertJsonCount($count, 'shipping_methods')
        ->assertJsonMissingPath('payment_methods');

    postJson(route('shop.erosallure.checkout.shipping'), ['shipping_method' => 'flatrate_flatrate'])
        ->assertOk()->assertJsonPath('step', 'review')
        ->assertJsonPath('cart.shipping_method', 'flatrate_flatrate')
        ->assertJsonPath('cart.payment_method', 'moneytransfer');
})->with([[['free', 'flatrate'], 2], [['flatrate'], 1]]);

it('leaves the shopper at the step with no available option', function (array $carriers, array $payments, string $step, string $field) {
    mobileCheckoutOptions($carriers, $payments);
    $id = $this->addProductToCart($this->createSimpleProduct()->id)->json('data.id');

    postJson(route('shop.erosallure.checkout.proceed'), [
        'billing' => $this->storefrontAddress(['use_for_shipping' => true]),
    ])->assertOk()->assertJsonPath('step', $step)->assertJsonCount(0, $field);

    $this->assertDatabaseMissing('cart_payment', ['cart_id' => $id]);
})->with([
    [[], ['moneytransfer'], 'shipping', 'shipping_methods'],
    [['free'], [], 'payment', 'payment_methods'],
]);

it('refuses a shipping method that is no longer available', function () {
    mobileCheckoutOptions(['free', 'flatrate'], ['moneytransfer']);
    $id = $this->addProductToCart($this->createSimpleProduct()->id)->json('data.id');

    postJson(route('shop.erosallure.checkout.proceed'), [
        'billing' => $this->storefrontAddress(['use_for_shipping' => true]),
    ])->assertOk();

    postJson(route('shop.erosallure.checkout.shipping'), ['shipping_method' => 'absent'])
        ->assertForbidden()->assertJsonPath('redirect_url', route('shop.checkout.cart.index'));

    $this->assertDatabaseMissing('cart_payment', ['cart_id' => $id]);
});
