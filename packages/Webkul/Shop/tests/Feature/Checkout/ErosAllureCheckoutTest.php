<?php

use Illuminate\Support\Facades\Mail;

it('snapshots supplier sources during actual storefront checkout without exposing them to shoppers', function () {
    Mail::fake();
    $this->setConfig('sales.checkout.shopping_cart.allow_guest_checkout', '1');
    $product = $this->createSimpleProduct();
    $source = 'https://supplier.example/products/private-source?variant=123';
    $product->update(['supplier_url' => $source]);

    $response = $this->placeOrder($product);
    $order = $this->assertOrderPlaced($response);
    $item = $order->all_items->first();

    expect($item->supplier_url)->toBe($source)
        ->and($item->toArray())->not->toHaveKey('supplier_url');

    $response->assertDontSee($source, false);
    $this->get(route('shop.checkout.onepage.success'))->assertOk()->assertDontSee($source, false);
});

it('rejects non US delivery through the storefront address endpoint', function () {
    $this->setConfig('sales.checkout.shopping_cart.allow_guest_checkout', '1');
    $product = $this->createSimpleProduct();
    $this->addProductToCart($product->id)->assertOk();

    $this->postJson(route('shop.checkout.onepage.addresses.store'), [
        'billing' => $this->storefrontAddress([
            'country' => 'CA',
            'state' => 'ON',
            'use_for_shipping' => true,
        ]),
    ])->assertUnprocessable()->assertJsonValidationErrorFor('billing.country');
});

it('accepts foreign billing with a separate US shipping address', function () {
    $this->setConfig('sales.checkout.shopping_cart.allow_guest_checkout', '1');
    $product = $this->createSimpleProduct();
    $this->addProductToCart($product->id)->assertOk();

    $this->postJson(route('shop.checkout.onepage.addresses.store'), [
        'billing' => $this->storefrontAddress([
            'country' => 'CA',
            'state' => 'ON',
            'use_for_shipping' => false,
        ]),
        'shipping' => $this->storefrontAddress(),
    ])->assertOk()->assertJsonPath('redirect', false);
});
