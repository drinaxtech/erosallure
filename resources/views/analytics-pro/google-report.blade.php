<x-admin::layouts>
    <x-slot:title>Google Analytics — Read-only report</x-slot>
    <section class="grid gap-4">
        <header>
            <a class="text-blue-600 underline" href="{{ route('admin.marketing.analytics_pro.index',['channel'=>$channel,'days'=>$days]) }}">Back to Analytics Pro</a>
            <h1 class="text-2xl font-bold">Google Analytics 4</h1>
            <p>Property {{ $property }} · {{ $days }} complete days through yesterday · {{ $channel }}</p>
            <p class="text-sm text-gray-500">This report reads existing aggregate GA4 data. It does not install tags or send storefront events.</p>
        </header>
        @if ($error)
            <p role="alert" class="rounded bg-red-100 p-3 text-red-800">{{ $error }}</p>
        @elseif ($result)
            @if ($result['empty'])<p>No report rows were returned. This does not establish that a tracking tag is installed.</p>@endif
            @if ($result['thresholded'])<p>Google applied privacy thresholding; some data may be withheld.</p>@endif
            <div class="grid grid-cols-2 gap-3 md:grid-cols-3">
                @foreach (['activeUsers'=>'Active users','sessions'=>'Sessions','screenPageViews'=>'Page / screen views','ecommercePurchases'=>'E-commerce purchases','purchaseRevenue'=>'Purchase revenue'] as $key=>$label)
                    <div class="rounded-lg bg-white p-4 dark:bg-gray-900">
                        <p class="text-sm text-gray-500">{{ $label }}</p>
                        <p class="text-2xl font-bold">
                            @if ($result['metrics'][$key] === null)
                                —
                            @elseif ($key === 'purchaseRevenue')
                                {{ $result['currency'] ?? '' }} {{ number_format((float)$result['metrics'][$key], 2) }}
                            @else
                                {{ number_format((float)$result['metrics'][$key]) }}
                            @endif
                        </p>
                    </div>
                @endforeach
            </div>
            <p class="text-sm text-gray-500">Google's attribution and reporting identity can differ from Bagisto order records. Keep these totals separate.</p>
        @endif
    </section>
</x-admin::layouts>
