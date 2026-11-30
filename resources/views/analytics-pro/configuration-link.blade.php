@if (bouncer()->hasPermission('marketing.analytics_pro'))
    <a class="text-blue-600 underline" href="{{ route('admin.marketing.analytics_pro.index') }}">Open Analytics Pro reports and encrypted credentials</a>
@endif
<p class="text-sm text-gray-500">GTM supports worldwide or US sitewide measurement with denied storage defaults and no separate prompt, or legacy reviewed-page opt-in. Worldwide mode needs no country header or page approval. Optional standard Ads purchase trigger; detailed commerce event uploads and enhanced matching remain disabled. Read-only GA4 reports are available from the dashboard.</p>
