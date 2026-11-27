@php
    $labels = 'shop::app.emails.orders.';
    $title = __($labels . $kind . '.title');
    $start = core()->getCurrentLocale()?->direction === 'rtl' ? 'right' : 'left';
    $end = $start === 'left' ? 'right' : 'left';
    $currency = $order->order_currency_code;
    $dateFormat = app()->getLocale() === 'en' ? 'M j, Y, g:i A' : 'Y-m-d H:i';
    $orderLink = '<a style="color:#911345;font-weight:bold;" href="' . e(route('shop.customers.account.orders.view', $order->id)) . '">#' . e($order->increment_id) . '</a>';
@endphp
@component('shop::emails.layout', ['title' => $title])
    <h1 class="mail-title" style="margin:0 0 14px;font:700 30px/36px Arial,Helvetica,sans-serif;color:#142d39;">{{ $title }}</h1>
    <p style="margin:0 0 6px;">{{ __('shop::app.emails.dear', ['customer_name' => $order->customer_full_name]) }},</p>
    <p style="margin:0 0 24px;">
        @lang($labels . $kind . '.greeting', [
            'order_id' => $orderLink,
            'invoice_id' => e($document->increment_id ?? $document->id),
            'created_at' => e(core()->formatDate($order->created_at, $dateFormat)),
        ])
    </p>

    @if ($kind === 'shipped')
        @include('shop::emails.orders.tracking')
    @endif

    <h2 style="margin:0 0 10px;font:700 18px/24px Arial,Helvetica,sans-serif;color:#142d39;">{{ __($labels . $kind . '.summary') }}</h2>
    @include('shop::emails.orders.items')

    @if ($kind !== 'shipped')
        @include('shop::emails.orders.totals')
    @endif

    @include('shop::emails.orders.details')
@endcomponent
