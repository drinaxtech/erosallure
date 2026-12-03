@php
    $analyticsProEnabled = false;
    try { $analyticsProEnabled = app(\App\AnalyticsPro\Services\Settings::class)->trackingAvailable(); } catch (\Throwable) {}
@endphp
@if ($analyticsProEnabled)
{{-- Public endpoints only. Do not embed session values into FPC HTML. --}}
<script defer src="{{ asset('analytics-pro/analytics-v1.3.1.js') }}" data-ap-state="{{ route('shop.analytics_pro.state',[],false) }}" data-ap-events="{{ route('shop.analytics_pro.events',[],false) }}" data-ap-consent="{{ route('shop.analytics_pro.consent',[],false) }}" data-ap-page="{{ request()->routeIs('shop.search.index') ? 'search' : (request()->routeIs('shop.checkout.cart.index') ? 'cart' : 'other') }}"></script>
@endif
{{-- Public route metadata only. Server checks current channel settings and consent on every request. --}}
<script defer src="{{ asset('analytics-pro/google-tag-v1.8.2.js') }}" data-ap-google-version="1.8.2"
    data-ap-google-page="{{ request()->routeIs('shop.home.index') ? 'home' : (request()->routeIs('shop.home.contact_us') ? 'contact' : (request()->routeIs('shop.checkout.onepage.success') ? 'success' : (request()->routeIs('shop.checkout.onepage.index') ? 'checkout' : 'other'))) }}"
    data-ap-google-page-kind="{{ request()->routeIs('shop.search.index') ? 'search' : (request()->routeIs('shop.checkout.cart.index') ? 'cart' : (request()->routeIs('shop.product_or_category.index') ? 'catalog' : '')) }}"
    data-ap-google-cart-store="{{ route('shop.api.checkout.cart.store', [], false) }}"
    data-ap-google-state="{{ route('shop.analytics_pro.google_tag.state', [], false) }}"
    data-ap-google-consent="{{ route('shop.analytics_pro.google_tag.consent', [], false) }}"
    data-ap-google-purchase="{{ route('shop.analytics_pro.google_tag.purchase', [], false) }}"
    data-ap-google-journey="{{ route('shop.analytics_pro.google_tag.journey', [], false) }}"></script>
