@php
    $shipping = $order->shipping_address;
    $billing = $order->billing_address;
    $method = $order->payment?->method;
    $hasShipping = $shipping || filled($order->shipping_title);
    $hasBilling = $billing || filled($method);
@endphp
@if ($hasShipping || $hasBilling)
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="table-layout:fixed;">
        <tr>
            @if ($hasShipping)
                <td class="mail-detail" valign="top" width="{{ $hasBilling ? '50%' : '100%' }}" style="padding:18px 0 0;padding-{{ $end }}:10px;font:14px/20px Arial,Helvetica,sans-serif;overflow-wrap:anywhere;">
                    @if ($shipping)
                        @include('shop::emails.orders.address', ['address' => $shipping, 'heading' => __($labels . 'shipping-address')])
                    @endif
                    @if (filled($order->shipping_title))
                        <p style="margin:0;font-weight:bold;color:#172d38;">{{ __($labels . 'shipping') }}</p>
                        <p style="margin:2px 0 0;">{{ $order->shipping_title }}</p>
                    @endif
                </td>
            @endif
            @if ($hasBilling)
                <td class="mail-detail" valign="top" width="{{ $hasShipping ? '50%' : '100%' }}" style="padding:18px 0 0;font:14px/20px Arial,Helvetica,sans-serif;overflow-wrap:anywhere;">
                    @if ($billing)
                        @include('shop::emails.orders.address', ['address' => $billing, 'heading' => __($labels . 'billing-address')])
                    @endif
                    @if (filled($method))
                        <p style="margin:0;font-weight:bold;color:#172d38;">{{ __($labels . 'payment') }}</p>
                        <p style="margin:2px 0 0;">{{ core()->getConfigData('sales.payment_methods.' . $method . '.title') ?: $method }}</p>
                        @php
                            $details = config('payment_methods.' . $method . '.class') ? \Webkul\Payment\Payment::getAdditionalDetails($method) : null;
                        @endphp
                        @if ($details)
                            <p style="margin:6px 0 0;"><strong>{{ data_get($details, 'title') }}</strong><br>{!! nl2br(e(data_get($details, 'value'))) !!}</p>
                        @endif
                    @endif
                </td>
            @endif
        </tr>
    </table>
@endif
