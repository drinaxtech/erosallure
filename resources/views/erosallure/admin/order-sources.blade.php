@php
    $sources = app(\App\ErosAllure\SupplierRepository::class)->orderSources([$order->id])->get($order->id, collect());
@endphp
<section class="mt-4 rounded-lg border border-gray-200 p-4 dark:border-gray-800">
    <h2 class="mb-2 text-base font-semibold text-gray-800 dark:text-white">@lang('erosallure.order-sources')</h2>
    <p class="mb-4 text-sm text-gray-600 dark:text-gray-300">@lang('erosallure.snapshot-help')</p>
    <div class="overflow-x-auto">
        <table class="w-full text-left text-sm">
            <thead><tr class="border-b dark:border-gray-800">
                <th class="p-2">@lang('erosallure.product')</th>
                <th class="p-2">@lang('erosallure.quantity')</th>
                <th class="p-2">@lang('erosallure.supplier-url')</th>
            </tr></thead>
            <tbody>
                @foreach ($sources as $source)
                    <tr class="border-b dark:border-gray-800">
                        <td class="p-2">{{ $source->name }}<br><span class="text-gray-500">{{ $source->sku }}</span></td>
                        <td class="p-2">{{ (float) $source->qty_ordered }}</td>
                        <td class="p-2">
                            @if ($source->supplier_url)
                                <a href="{{ $source->supplier_url }}" target="_blank" rel="noopener noreferrer" class="text-blue-600 underline dark:text-blue-400">@lang('erosallure.open-source')</a>
                            @else
                                <span class="text-gray-500">@lang('erosallure.no-source')</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>
