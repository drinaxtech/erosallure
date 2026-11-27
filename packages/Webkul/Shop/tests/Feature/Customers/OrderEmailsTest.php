<?php

use Illuminate\Support\Facades\Mail;
use Webkul\Shop\Mail\Order\CreatedNotification;
use Webkul\Shop\Mail\Order\InvoicedNotification;
use Webkul\Shop\Mail\Order\ShippedNotification;

it('links only the current shipment number and lists only its items', function () {
    Mail::fake();

    $order = $this->createGuestOrder(items: [
        ['product' => $this->createSimpleProduct(), 'name' => 'First parcel item'],
        ['product' => $this->createSimpleProduct(), 'name' => 'Later parcel item'],
    ]);
    $shipment = $this->shipOrder($order, [$order->items->first()->id => 1]);
    $shipment->track_number = '  EA/12 +#&  ';
    $shipment->carrier_title = 'Parcel service';

    expect((new ShippedNotification($shipment))->render())
        ->toContain('https://t.17track.net/en#nums=EA%2F12%20%2B%23%26', 'EA/12 +#&amp;', 'First parcel item')
        ->not->toContain('Later parcel item');

    $shipment->track_number = ' ';

    expect((new ShippedNotification($shipment))->render())
        ->toContain('Parcel service', 'First parcel item')
        ->not->toContain('17track.net');
});

it('uses the tax-inclusive subtotal and the order currency in a receipt', function () {
    $this->setConfig('sales.taxes.sales.display_subtotal', 'including_tax');
    $order = $this->createOrder(['sub_total_incl_tax' => 25.73], [['price' => 23]]);
    $order->shipping_address->phone = '+12025550101';
    $order->billing_address->phone = '+12025550102';

    expect((new CreatedNotification($order))->render())
        ->toContain(core()->formatPrice(25.73, $order->order_currency_code))
        ->toContain('tel:+12025550101', 'tel:+12025550102', route('shop.customers.account.orders.view', $order->id))
        ->not->toContain('17track.net');
});

it('uses the partial invoice items and total and keeps the invoice PDF', function () {
    Mail::fake();

    $order = $this->createOrder(items: [
        ['name' => 'Invoiced item', 'price' => 29.75],
        ['name' => 'Item awaiting invoice', 'price' => 41.50],
    ]);
    $invoice = $this->invoiceOrder($order, [$order->items->first()->id => 1]);
    $mail = new InvoicedNotification($invoice);

    expect($mail->render())
        ->toContain('Invoiced item', core()->formatPrice($invoice->grand_total, $order->order_currency_code))
        ->not->toContain('Item awaiting invoice', core()->formatPrice($order->grand_total, $order->order_currency_code));

    $attachments = $mail->attachments();
    expect($attachments)->toHaveCount(1)
        ->and($attachments[0]->as)->toBe('invoice-'.$invoice->id.'.pdf')
        ->and($attachments[0]->mime)->toBe('application/pdf');
});
