@if (bouncer()->hasPermission('marketing.analytics_pro'))
    <a class="text-blue-600 underline" href="{{ route('admin.marketing.analytics_pro.index') }}">Open Analytics Pro reports and encrypted credentials</a>
@endif
<p class="text-sm text-gray-500">External tracking is locked for this catalog; no provider scripts or API requests are sent.</p>
