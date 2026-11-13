<?php

use Webkul\Core\Models\Currency;
use Webkul\Sales\Models\Order;

use function Pest\Laravel\get;
use function Pest\Laravel\withSession;

// ============================================================================
// Order Confirmation
// ============================================================================

it('shows the saved guest order details and never exposes supplier sources', function () {
    $order = $this->createGuestOrder([
        'customer_email' => 'confirmation@example.test',
        'order_currency_code' => 'USD',
        'sub_total' => 200,
        'sub_total_incl_tax' => 216,
        'shipping_amount' => 5,
        'shipping_amount_incl_tax' => 5,
        'tax_amount' => 16,
        'discount_amount' => 20,
        'coupon_code' => 'WELCOME10',
        'grand_total' => 201,
        'shipping_title' => 'Standard delivery',
    ], [[
        'name' => 'Saved wellness item',
        'sku' => 'EA-ORDER-SNAPSHOT',
        'qty_ordered' => 2,
        'price' => 100,
        'additional' => ['attributes' => [['attribute_name' => 'Color', 'option_label' => 'Rose']]],
    ]]);

    $order->items->first()->forceFill(['supplier_url' => 'https://supplier.example/private-source'])->save();
    $order->shipping_address->update(['address' => '123 Saved Shipping Street', 'country' => 'US', 'state' => 'CA']);
    $order->billing_address->update(['address' => '456 Saved Billing Street', 'country' => 'US', 'state' => 'NY']);
    $order->payment->update(['method_title' => 'Saved payment title']);

    withSession(['order_id' => $order->id]);

    get(route('shop.checkout.onepage.success'))
        ->assertOk()
        ->assertSeeText($order->increment_id)
        ->assertSeeText('Saved wellness item')
        ->assertSeeText('EA-ORDER-SNAPSHOT')
        ->assertSeeText('Rose')
        ->assertSeeText('2 items')
        ->assertSeeText('confirmation@example.test')
        ->assertSeeText('123 Saved Shipping Street')
        ->assertSeeText('456 Saved Billing Street')
        ->assertSeeText('Standard delivery')
        ->assertSeeText('Saved payment title')
        ->assertSeeText('WELCOME10')
        ->assertSeeText(core()->formatPrice(201, 'USD'))
        ->assertDontSee('https://supplier.example/private-source')
        ->assertDontSee('data-testid="success-view-order"', false);
});

it('uses the order currency and saved amounts for every tax display mode', function (string $display) {
    Currency::query()->firstOrCreate(['code' => 'EUR'], ['name' => 'Euro', 'symbol' => '€', 'decimal' => 2]);

    $this->setConfig([
        'sales.taxes.sales.display_prices' => $display,
        'sales.taxes.sales.display_subtotal' => $display,
        'sales.taxes.sales.display_shipping_amount' => $display,
    ]);

    $order = $this->createGuestOrder([
        'order_currency_code' => 'EUR',
        'sub_total' => 100,
        'sub_total_incl_tax' => 110,
        'shipping_amount' => 5,
        'shipping_amount_incl_tax' => 5.5,
        'tax_amount' => 10.5,
        'grand_total' => 115.5,
    ], [['price' => 100, 'price_incl_tax' => 110, 'total_incl_tax' => 110]]);

    withSession(['order_id' => $order->id]);

    $response = get(route('shop.checkout.onepage.success'))
        ->assertOk()
        ->assertSeeText(core()->formatPrice(115.5, 'EUR'))
        ->assertSeeText('All amounts are in EUR.')
        ->assertSeeText(core()->formatPrice($display === 'excluding_tax' ? 100 : 110, 'EUR'));

    if ($display === 'both') {
        $response->assertSeeText(core()->formatPrice(100, 'EUR'))->assertSeeText('excl. tax');
    }
})->with(['excluding_tax', 'including_tax', 'both']);

it('links to order management only for the customer who owns the order', function (bool $owner) {
    $order = $this->createOrder();

    $this->loginAsCustomer($owner ? $order->customer : null);

    withSession(['order_id' => $order->id]);

    $response = get(route('shop.checkout.onepage.success'))->assertOk();

    if ($owner) {
        $response->assertSee('data-testid="success-view-order"', false)
            ->assertSee(route('shop.customers.account.orders.view', $order->id));
    } else {
        $response->assertDontSee('data-testid="success-view-order"', false);
    }
})->with([true, false]);

it('requires the checkout session and does not look up orders by query parameters', function () {
    $order = $this->createGuestOrder();

    get(route('shop.checkout.onepage.success', ['order_id' => $order->id]))
        ->assertRedirect(route('shop.checkout.cart.index'));
});

it('renders digital orders without shipping and preserves snapshots when a product is deleted', function () {
    $product = $this->createVirtualProduct();
    $order = $this->createGuestOrder(['shipping_method' => null], [['product' => $product, 'name' => 'Saved digital item']]);

    $order->shipping_address->delete();
    $product->delete();

    withSession(['order_id' => $order->id]);

    get(route('shop.checkout.onepage.success'))
        ->assertOk()
        ->assertSeeText('Saved digital item')
        ->assertDontSeeText(trans('erosallure.order-success.ship-to'))
        ->assertDontSeeText(trans('erosallure.order-success.delivery-updates'));
});

it('escapes stored order text and reports pending payment without claiming it is paid', function () {
    $order = $this->createGuestOrder(['status' => Order::STATUS_PENDING_PAYMENT], [[
        'name' => '<script>alert("order")</script>',
        'additional' => ['attributes' => [['attribute_name' => 'Personalization', 'option_label' => '<img src=x onerror=alert(1)>']]],
    ]]);

    withSession(['order_id' => $order->id]);

    get(route('shop.checkout.onepage.success'))
        ->assertOk()
        ->assertSee('&lt;script&gt;', false)
        ->assertDontSee('<script>alert("order")</script>', false)
        ->assertSee('&lt;img src=x onerror=alert(1)&gt;', false)
        ->assertSeeText('Pending Payment')
        ->assertDontSeeText('Payment successful');
});
