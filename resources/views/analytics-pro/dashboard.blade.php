<x-admin::layouts>
    <x-slot:title>Analytics Pro</x-slot>
    <section class="grid gap-4" style="max-width:1400px">
        <header class="flex flex-wrap items-center justify-between gap-3">
            <div><p class="text-xs font-semibold text-gray-500">EROSALLURE / FIRST-PARTY ANALYTICS</p><h1 class="text-2xl font-bold text-gray-800 dark:text-white">Analytics Pro</h1><p class="text-sm text-gray-500">Restricted Google measurement available · {{ $active ? 'Module enabled' : 'Module disabled' }} · {{ $automaticBehavior ? 'Automatic anonymous e-commerce counts' : ($behavior ? 'Legacy opt-in analytics available' : 'Behavioral analytics disabled') }}</p></div>
            <a class="text-blue-600 underline" href="{{ route('admin.configuration.index','analytics_pro/general') }}">Configuration</a>
        </header>
        @if ($errors->any())<div role="alert" class="rounded bg-red-100 p-3 text-red-800">{{ $errors->first() }}</div>@endif
        @if (session('success'))<p role="status" class="rounded bg-green-100 p-3 text-green-800">{{ session('success') }}</p>@endif
        <form method="GET" class="flex flex-wrap items-end gap-3 rounded-lg bg-white p-4 dark:bg-gray-900">
            <label>Channel <select name="channel" class="rounded border p-2">@foreach ($channels as $code)<option value="{{ $code }}" @selected($channel === $code)>{{ $code }}</option>@endforeach</select></label>
            <label>Period <select name="days" class="rounded border p-2">@foreach ([7,30,90] as $period)<option value="{{ $period }}" @selected($days === $period)>{{ $period }} days</option>@endforeach</select></label>
            <button class="primary-button" type="submit">Apply</button>
        </form>
        <div class="rounded-lg bg-white p-4 dark:bg-gray-900">
            <h2 class="mb-2 text-lg font-semibold">Google Analytics 4 — read-only reports</h2>
            <p class="mb-3 text-sm text-gray-500">Retrieve aggregate reporting from your configured GA4 property. No shop events or customer data are uploaded.</p>
            <form method="POST" action="{{ route('admin.marketing.analytics_pro.google_report') }}">
                @csrf
                <input type="hidden" name="channel" value="{{ $channel }}">
                <input type="hidden" name="days" value="{{ $days }}">
                <button type="submit" class="primary-button">Load Google report</button>
            </form>
            <p class="mt-2 text-sm text-gray-500">Requires a server-mounted Google service account key and Viewer access to the property. See upgrade instructions.</p>
        </div>
        <div class="rounded-lg bg-white p-4 dark:bg-gray-900"><h2 class="mb-3 text-lg font-semibold">Order records (not ad attribution)</h2><p class="mb-3 text-sm text-gray-500">Placed orders by currency, excluding cancelled/fraud. Includes unpaid orders and is not net revenue.</p>
            @forelse ($orders as $row)<p>{{ $row->currency }} {{ number_format((float)$row->total,2) }} — {{ $row->orders }} orders</p>@empty<p>No orders for this period.</p>@endforelse
        </div>
        <div class="rounded-lg bg-white p-4 dark:bg-gray-900">
            <h2 class="text-lg font-semibold">Anonymous storefront page views</h2>
            <p class="mt-2 text-2xl font-bold">{{ number_format($pageViews) }}</p>
            <p class="mt-2 text-sm text-gray-500">{{ $pageViewEnabled ? 'Automatic counter enabled' : 'Automatic counter disabled' }} · Successful storefront HTML requests, not unique visitors. Includes possible bot traffic and excludes pages served entirely outside Laravel. No visitor identifiers, product IDs, URLs or search terms are stored by this counter.</p>
        </div>
        <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
            @foreach (['view_item'=>'Product views','add_to_cart'=>'Cart additions','begin_checkout'=>'Checkout starts','purchase'=>'Eligible purchases'] as $event=>$label)
                <div class="rounded-lg bg-white p-4 dark:bg-gray-900"><p class="text-sm text-gray-500">{{ $label }}</p><p class="mt-2 text-2xl font-bold">{{ number_format($counts[$event]??0) }}</p></div>
            @endforeach
        </div>
        <div class="rounded-lg bg-white p-4 dark:bg-gray-900"><h2 class="mb-2 text-lg font-semibold">Canonical event counts</h2><p class="mb-4 text-sm text-gray-500">Counts are occurrences, not unique visitors. Automatic events are daily aggregates; historical opt-in records and transactional records are included. Checkout starts count successful checkout page loads in automatic mode (including reloads).</p>
            @foreach (array_merge(['page_view'], \App\AnalyticsPro\Services\Recorder::EVENTS) as $event)
                <div class="flex items-center justify-between border-b py-2 dark:border-gray-700"><code>{{ $event }}</code><span>{{ number_format($counts[$event]??0) }}</span></div>
            @endforeach
        </div>
        <div class="rounded-lg bg-white p-4 dark:bg-gray-900"><h2 class="mb-3 text-lg font-semibold">Recorded merchandise values</h2><p class="text-sm text-gray-500">Purchase and refund rows are separate; do not add currencies or order-placed totals to purchase totals.</p>
            @forelse ($revenue as $row)<div class="flex justify-between border-b py-2"><span>{{ $row->event_name }} · {{ $row->currency }} · {{ $row->events }} events</span><strong>{{ number_format((float)$row->merchandise_value,2) }}</strong></div>@empty<p>No transactional events yet.</p>@endforelse
        </div>
        <details class="rounded-lg bg-white p-4 dark:bg-gray-900"><summary class="cursor-pointer font-semibold">Daily event trend</summary><div class="mt-3 max-h-80 overflow-auto"><table class="w-full text-sm"><thead><tr><th class="text-left">Day</th><th class="text-left">Event</th><th class="text-right">Count</th></tr></thead><tbody>@foreach($daily as $row)<tr><td>{{ $row->day }}</td><td>{{ $row->event_name }}</td><td class="text-right">{{ $row->total }}</td></tr>@endforeach</tbody></table></div></details>
        <div class="rounded-lg bg-white p-4 dark:bg-gray-900"><h2 class="mb-2 text-lg font-semibold">Product performance</h2><p class="mb-3 text-sm text-gray-500">Top 100 by product views. Daily anonymous product counts are combined with historical detailed records. Purchased and cart-added columns count quantities, not sessions.</p><div class="overflow-x-auto"><table class="w-full text-sm"><thead><tr><th class="text-left">Product ID / SKU</th><th class="text-right">Views</th><th class="text-right">Added units</th><th class="text-right">Purchased units</th></tr></thead><tbody>@forelse($products as $row)<tr class="border-b dark:border-gray-700"><td class="py-2">{{ $row->product_id }} / {{ $names[$row->product_id] ?? 'Archived' }}</td><td class="text-right">{{ $row->views }}</td><td class="text-right">{{ $row->additions }}</td><td class="text-right">{{ $row->purchased }}</td></tr>@empty<tr><td colspan="4" class="py-2">No product events yet.</td></tr>@endforelse</tbody></table></div></div>
        <div class="rounded-lg bg-white p-4 dark:bg-gray-900">
            <h2 class="mb-2 text-lg font-semibold">Category performance (first-party)</h2>
            <p class="mb-3 text-sm text-gray-500">Real catalog categories, including variant parent categories. Uses current catalog assignments and the selected channel and period. Counts product views and units, not unique sessions or attributed ad conversions. Categories may overlap; do not sum rows as store totals. No category data is sent to Google.</p>
            @if ($categories === null)
                <p class="text-sm text-gray-500">Category report temporarily unavailable. Existing reports are unaffected.</p>
            @else
                <div class="overflow-x-auto"><table class="w-full text-sm"><thead><tr><th class="text-left">Category</th><th class="text-right">Views</th><th class="text-right">Added units</th><th class="text-right">Purchased units</th></tr></thead><tbody>
                    @forelse ($categories as $row)
                        <tr class="border-b dark:border-gray-700"><td class="py-2">{{ $categoryNames[$row->category_id] ?? ('Category #'.$row->category_id) }}</td><td class="text-right">{{ number_format((float)$row->views) }}</td><td class="text-right">{{ number_format((float)$row->additions) }}</td><td class="text-right">{{ number_format((float)$row->purchased) }}</td></tr>
                    @empty
                        <tr><td colspan="4" class="py-2">No category events yet.</td></tr>
                    @endforelse
                </tbody></table></div>
            @endif
        </div>
        <details class="rounded-lg bg-white p-4 dark:bg-gray-900"><summary class="cursor-pointer font-semibold">Provider event mapping (reference only)</summary><div class="mt-3 overflow-x-auto"><table class="w-full text-xs"><thead><tr><th>Event</th>@foreach(['ga4','meta','tiktok','snapchat','pinterest','reddit','x'] as $provider)<th class="p-2">{{ $provider }}</th>@endforeach</tr></thead><tbody>@foreach($mapping as $event=>$providers)<tr class="border-b"><td class="p-2 font-mono">{{ $event }}</td>@foreach($providers as $name)<td class="p-2">{{ $name ?? '—' }}</td>@endforeach</tr>@endforeach</tbody></table></div></details>
        <div class="rounded-lg bg-white p-4 dark:bg-gray-900"><h2 class="mb-2 text-lg font-semibold">Provider configuration &amp; health</h2><p class="mb-4 text-sm text-gray-500">IDs: Configure → Analytics Pro → Integrations. Stored tracking credentials are encrypted. Worldwide or US-only measurement defaults to denied storage. Direct mode can offer optional explicit cookie choices from Configure; legacy reviewed public pages remain available after opt-in. Worldwide mode does not require a country header. Optional standard Ads purchase delivery remains subject to Google policies. Catalog and category performance stays first-party; enhanced matching and social advertising tags remain disabled. The GA4 Data API reads aggregate reports.</p>
            @foreach ($platforms as $key=>$platform)
                <div class="mb-3 rounded border p-3 dark:border-gray-700"><div class="flex flex-wrap items-center justify-between gap-2"><strong>{{ $platform['label'] }}</strong><span class="text-sm text-gray-500">{{ $key === 'gtm' ? 'Worldwide / US / legacy mode (see settings)' : ($key === 'google_ads' ? 'Optional standard purchase trigger (see settings)' : 'Commerce / advertising delivery blocked') }} · {{ in_array($key,$stored,true) ? 'Credential stored' : ($platform['secret'] ? 'No credential' : 'No secret required') }}</span></div>
                @if ($platform['secret'] && bouncer()->hasPermission('marketing.analytics_pro.credentials'))
                    <form method="POST" action="{{ route('admin.marketing.analytics_pro.credentials') }}" class="mt-3 flex flex-wrap items-end gap-2">@csrf<input type="hidden" name="channel" value="{{ $channel }}"><input type="hidden" name="provider" value="{{ $key }}"><label class="flex flex-col text-sm">{{ $platform['secret'] }}<input type="password" autocomplete="new-password" name="secret" maxlength="4096" class="rounded border p-2" placeholder="Leave blank to retain"></label><button type="submit" class="primary-button">Save</button><button type="submit" name="remove" value="1" class="secondary-button">Remove</button></form>
                @endif</div>
            @endforeach
        </div>
    </section>
</x-admin::layouts>
