@php
    $order->loadMissing(['items.product.images', 'items.children.product.images', 'addresses', 'payment']);
    $currency = $order->order_currency_code;
    $displayPrices = core()->getConfigData('sales.taxes.sales.display_prices');
    $displaySubtotal = core()->getConfigData('sales.taxes.sales.display_subtotal');
    $displayShipping = core()->getConfigData('sales.taxes.sales.display_shipping_amount');
    $canViewOrder = ! $order->is_guest
        && auth()->guard('customer')->check()
        && (int) auth()->guard('customer')->id() === (int) $order->customer_id;
    $paymentTitle = $order->payment?->method_title
        ?: ($order->payment ? core()->getConfigData('sales.payment_methods.'.$order->payment->method.'.title') : null);
@endphp

<x-shop::layouts :has-feature="false">
    <x-slot:title>
        @lang('shop::app.checkout.success.thanks')
    </x-slot>

    <div class="ea-order-success">
        {!! view_render_event('bagisto.shop.checkout.success.image.before', ['order' => $order]) !!}

        <div class="ea-order-check" aria-hidden="true">
            <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                <path d="m5 12 4 4L19 6" />
            </svg>
        </div>

        {!! view_render_event('bagisto.shop.checkout.success.image.after', ['order' => $order]) !!}

        <div class="ea-order-intro" v-pre>
            <p class="ea-eyebrow">@lang('erosallure.order-success.received')</p>
            <h1>@lang('shop::app.checkout.success.thanks')</h1>
            <p class="ea-order-email">
                @lang('erosallure.order-success.email-info')
                @if ($order->customer_email)
                    <strong>{{ $order->customer_email }}</strong>
                @endif
            </p>

            @if (! empty($order->checkout_message))
                <p class="ea-order-message">{!! nl2br(e($order->checkout_message)) !!}</p>
            @endif

            <dl class="ea-order-reference">
                <div>
                    <dt>@lang('erosallure.order-success.order-number')</dt>
                    <dd data-testid="success-order-number">
                        @if ($canViewOrder)
                            <a href="{{ route('shop.customers.account.orders.view', $order->id) }}">#{{ $order->increment_id }}</a>
                        @else
                            #{{ $order->increment_id }}
                        @endif
                    </dd>
                </div>
                <div>
                    <dt>@lang('erosallure.order-success.placed-on')</dt>
                    <dd><time datetime="{{ $order->created_at->toIso8601String() }}">{{ core()->formatDate($order->created_at, 'M j, Y') }}</time></dd>
                </div>
                <div>
                    <dt>@lang('shop::app.customers.account.orders.view.status')</dt>
                    <dd><span class="ea-order-status" data-testid="success-order-status">{{ $order->status_label }}</span></dd>
                </div>
            </dl>
        </div>

        <div class="ea-order-columns" v-pre>
            <div class="ea-order-main">
                <section class="ea-order-card" aria-labelledby="ea-order-items-title">
                    <div class="ea-order-card-heading">
                        <h2 id="ea-order-items-title">@lang('erosallure.order-success.your-items')</h2>
                        <span>{{ trans_choice('erosallure.order-success.item-count', (int) $order->total_qty_ordered, ['count' => (int) $order->total_qty_ordered]) }}</span>
                    </div>
                    <ul class="ea-order-items">
                        @foreach ($order->items as $item)
                            @php
                                $orderedItem = $item->type === 'configurable' ? ($item->children->first() ?? $item) : $item;
                                $imageProduct = $orderedItem->product?->images->isNotEmpty() ? $orderedItem->product : $item->product;
                                $itemImage = $imageProduct ? product_image()->getProductBaseImage($imageProduct) : null;
                            @endphp
                            <li class="ea-order-item" data-testid="success-order-item">
                                <div class="ea-order-item-image" aria-hidden="true">
                                    @if ($itemImage)
                                        <img src="{{ $itemImage['small_image_url'] }}" alt="" width="80" height="96" loading="lazy" decoding="async">
                                    @else
                                        <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="M5 7h14l1 14H4L5 7Z M8 7V5a4 4 0 0 1 8 0v2" />
                                        </svg>
                                    @endif
                                </div>
                                <div class="ea-order-item-details">
                                    <h3>{{ $item->name }}</h3>
                                    @foreach ($item->additional['attributes'] ?? [] as $attribute)
                                        <p class="ea-order-option">
                                            <span>{{ $attribute['attribute_name'] ?? '' }}:</span>
                                            {{ ($attribute['attribute_type'] ?? '') === 'file' ? basename($attribute['option_label'] ?? '') : ($attribute['option_label'] ?? '') }}
                                        </p>
                                    @endforeach
                                    <p class="ea-order-sku">@lang('shop::app.customers.account.orders.view.information.sku'): {{ $orderedItem->sku }}</p>
                                    <div class="ea-order-item-quantity">
                                        <span>@lang('erosallure.quantity'): {{ (int) $item->qty_ordered }}</span>
                                        <span>
                                            @include('erosallure.storefront.order-amount', ['amount' => $item->price, 'includingTax' => $item->price_incl_tax, 'display' => $displayPrices])
                                            @lang('erosallure.order-success.each')
                                        </span>
                                    </div>
                                </div>
                                <strong class="ea-order-item-total">
                                    @include('erosallure.storefront.order-amount', ['amount' => $item->total, 'includingTax' => $item->total_incl_tax, 'display' => $displayPrices])
                                </strong>
                            </li>
                        @endforeach
                    </ul>
                </section>

                <section class="ea-order-card" aria-labelledby="ea-order-details-title">
                    <div class="ea-order-card-heading">
                        <h2 id="ea-order-details-title">@lang('erosallure.order-success.order-details')</h2>
                    </div>
                    <div class="ea-order-details-grid">
                        @if ($order->shipping_address)
                            <div>
                                <h3>@lang('erosallure.order-success.ship-to')</h3>
                                @include('erosallure.storefront.order-address', ['address' => $order->shipping_address])
                            </div>
                        @endif
                        @if ($order->billing_address)
                            <div>
                                <h3>@lang('erosallure.order-success.bill-to')</h3>
                                @include('erosallure.storefront.order-address', ['address' => $order->billing_address])
                            </div>
                        @endif
                        @if ($order->shipping_address)
                            <div>
                                <h3>@lang('shop::app.customers.account.orders.view.shipping-method')</h3>
                                <p>{{ $order->shipping_title ?: trans('erosallure.order-success.not-available') }}</p>
                                <p class="ea-order-muted">@lang('erosallure.order-success.discreet')</p>
                            </div>
                        @endif
                        <div>
                            <h3>@lang('shop::app.customers.account.orders.view.payment-method')</h3>
                            <p>{{ $paymentTitle ?: ($order->payment?->method ?: trans('erosallure.order-success.not-available')) }}</p>
                            @if ($order->payment?->method === 'moneytransfer' && core()->getConfigData('sales.payment_methods.moneytransfer.mailing_address'))
                                <p class="ea-order-payment-instructions">{{ core()->getConfigData('sales.payment_methods.moneytransfer.mailing_address') }}</p>
                            @endif
                        </div>
                    </div>
                </section>
            </div>

            <aside class="ea-order-sidebar" aria-label="@lang('shop::app.customers.account.orders.view.information.order-summary')">
                <section class="ea-order-card ea-order-totals">
                    <div class="ea-order-card-heading">
                        <h2>@lang('shop::app.customers.account.orders.view.information.order-summary')</h2>
                    </div>
                    <dl>
                        <div>
                            <dt>@lang('shop::app.customers.account.orders.view.information.subtotal')</dt>
                            <dd>@include('erosallure.storefront.order-amount', ['amount' => $order->sub_total, 'includingTax' => $order->sub_total_incl_tax, 'display' => $displaySubtotal])</dd>
                        </div>
                        @if ($order->shipping_address)
                            <div>
                                <dt>@lang('erosallure.order-success.shipping')</dt>
                                <dd>@include('erosallure.storefront.order-amount', ['amount' => $order->shipping_amount, 'includingTax' => $order->shipping_amount_incl_tax, 'display' => $displayShipping])</dd>
                            </div>
                        @endif
                        @if ((float) $order->discount_amount > 0)
                            <div class="ea-order-discount">
                                <dt>@lang('shop::app.customers.account.orders.view.information.discount') @if ($order->coupon_code)<small>{{ $order->coupon_code }}</small>@endif</dt>
                                <dd>-{{ core()->formatPrice($order->discount_amount, $currency) }}</dd>
                            </div>
                        @endif
                        <div>
                            <dt>@lang('shop::app.customers.account.orders.view.information.tax')</dt>
                            <dd>{{ core()->formatPrice($order->tax_amount, $currency) }}</dd>
                        </div>
                        <div class="ea-order-grand-total">
                            <dt>@lang('erosallure.order-success.order-total')</dt>
                            <dd data-testid="success-order-total">{{ core()->formatPrice($order->grand_total, $currency) }}</dd>
                        </div>
                    </dl>
                    <p class="ea-order-currency">@lang('erosallure.order-success.currency', ['currency' => $currency])</p>
                    @if (in_array($displaySubtotal, ['including_tax', 'both']) || in_array($displayShipping, ['including_tax', 'both']))
                        <p class="ea-order-tax-note">@lang('erosallure.order-success.tax-note')</p>
                    @endif
                </section>

                <section class="ea-order-next">
                    <h2>@lang('erosallure.order-success.whats-next')</h2>
                    <ol>
                        <li>
                            <strong>@lang('erosallure.order-success.keep-details')</strong>
                            <p>@lang('erosallure.order-success.keep-details-info')</p>
                        </li>
                        @if ($order->shipping_address)
                            <li>
                                <strong>@lang('erosallure.order-success.delivery-updates')</strong>
                                <p>@lang('erosallure.order-success.delivery-updates-info')</p>
                            </li>
                        @endif
                    </ol>
                </section>
            </aside>
        </div>

        {!! view_render_event('bagisto.shop.checkout.success.continue-shopping.before', ['order' => $order]) !!}

        <div class="ea-order-actions" v-pre>
            @if ($canViewOrder)
                <a class="ea-button" href="{{ route('shop.customers.account.orders.view', $order->id) }}" data-testid="success-view-order">@lang('erosallure.order-success.view-order')</a>
            @endif
            <a class="{{ $canViewOrder ? 'ea-order-secondary' : 'ea-button' }}" href="{{ route('shop.home.index') }}">@lang('shop::app.checkout.cart.index.continue-shopping')</a>
        </div>

        {!! view_render_event('bagisto.shop.checkout.success.continue-shopping.after', ['order' => $order]) !!}

        <p class="ea-order-help" v-pre>
            @lang('erosallure.order-success.need-help')
            <a href="{{ route('shop.home.contact_us') }}">@lang('erosallure.order-success.contact')</a>
        </p>
    </div>

    @if (isset($order))
        @push('scripts')
            <script>
                document.addEventListener('DOMContentLoaded', function () {
                    if (typeof gtag !== 'function') {
                        return;
                    }
    
                    gtag('event', 'conversion', {
                        'send_to': 'AW-18598333281/GKHHCLvswcAdEOGWsKRF',
                        'value': @json((float) $order->grand_total),
                        'currency': @json($order->order_currency_code),
                        'transaction_id': @json((string) $order->increment_id)
                    });
                });
            </script>
        @endpush
    @endif
</x-shop::layouts>
