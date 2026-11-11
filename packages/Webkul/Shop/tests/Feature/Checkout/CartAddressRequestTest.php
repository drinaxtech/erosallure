<?php

use function Pest\Laravel\postJson;

// ============================================================================
// State Validation
// ============================================================================

beforeEach(function () {
    $this->addProductToCart($this->createSimpleProduct()->id);
});

it('should fail the validation when the billing state belongs to another country', function () {
    postJson(route('shop.checkout.onepage.addresses.store'), [
        'billing' => $this->storefrontAddress([
            'country' => 'US',
            'state' => 'DL',
            'use_for_shipping' => true,
        ]),
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['billing.state' => trans('validation.in', ['attribute' => 'billing.state'])]);
});

it('should fail the validation when the shipping state belongs to another country', function () {
    postJson(route('shop.checkout.onepage.addresses.store'), [
        'billing' => $this->storefrontAddress([
            'country' => 'US',
            'state' => 'CA',
            'use_for_shipping' => false,
        ]),
        'shipping' => $this->storefrontAddress([
            'country' => 'US',
            'state' => 'DL',
        ]),
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrorFor('shipping.state')
        ->assertJsonMissingValidationErrors('billing.state');
});

it('should fail the validation when the state is not in the state list of the selected country', function () {
    postJson(route('shop.checkout.onepage.addresses.store'), [
        'billing' => $this->storefrontAddress([
            'country' => 'US',
            'state' => 'XX',
            'use_for_shipping' => true,
        ]),
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrorFor('billing.state');
});

it('should store valid billing states with a US delivery address', function (string $country, string $state) {
    postJson(route('shop.checkout.onepage.addresses.store'), [
        'billing' => $this->storefrontAddress([
            'country' => $country,
            'state' => $state,
            'postcode' => $country === 'GB' ? 'SW1A 1AA' : '90001',
            'use_for_shipping' => $country === 'US',
        ]),
        'shipping' => $this->storefrontAddress(),
    ])
        ->assertOk();

    $this->assertDatabaseHas('addresses', [
        'address_type' => 'cart_billing',
        'country' => $country,
        'state' => $state,
    ]);
})->with([
    'state from the country list' => ['US', 'CA'],
    'free-form state for a country without a list' => ['GB', 'Greater London'],
]);
