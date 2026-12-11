@php $window = trim((string) config('erosallure-homepage.delivery_window')); @endphp
<nav class="ea-home-trust" aria-label="@lang('erosallure-home.shopping-info')">
    <a href="{{ route('shop.cms.page', 'payment-policy') }}">
        <strong>@lang('erosallure-home.secure')</strong><span>@lang('erosallure-home.payment-link')</span>
    </a>
    <a href="{{ route('shop.cms.page', 'return-policy') }}">
        <strong>@lang('erosallure-home.returns')</strong><span>@lang('erosallure-home.returns-link')</span>
    </a>
    <a href="{{ route('shop.cms.page', 'shipping-policy') }}">
        <strong>@lang('erosallure-home.timing')</strong>
        <span>{{ $window !== '' && $window !== 'YOUR_US_DELIVERY_WINDOW' ? $window : trans('erosallure-home.timing-link') }}</span>
    </a>
</nav>
