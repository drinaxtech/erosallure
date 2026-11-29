@php
    $analyticsProEnabled = false;
    try { $analyticsProEnabled = app(\App\AnalyticsPro\Services\Settings::class)->trackingAvailable(); } catch (\Throwable) {}
@endphp
@if ($analyticsProEnabled)
{{-- Public endpoints only. Do not embed session values into FPC HTML. --}}
<script defer src="{{ asset('analytics-pro/analytics.js') }}?v=1.3.0" data-ap-state="{{ route('shop.analytics_pro.state',[],false) }}" data-ap-events="{{ route('shop.analytics_pro.events',[],false) }}" data-ap-consent="{{ route('shop.analytics_pro.consent',[],false) }}" data-ap-page="{{ request()->routeIs('shop.search.index') ? 'search' : (request()->routeIs('shop.checkout.cart.index') ? 'cart' : 'other') }}"></script>
@endif
