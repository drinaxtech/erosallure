@if (bouncer()->hasPermission('marketing.analytics_pro'))
    <a class="text-blue-600 underline" href="{{ route('admin.marketing.analytics_pro.index') }}">Open Analytics Pro reports and encrypted credentials</a>
@endif
<p class="text-sm text-gray-500">Storefront advertising tags and event uploads are blocked for this catalog. Read-only GA4 reports are available from the dashboard.</p>
