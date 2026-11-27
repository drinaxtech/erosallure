@php
    $priceDisplay = core()->getConfigData('sales.taxes.sales.display_prices');
    $quantityField = match ($kind) {
        'created' => 'qty_ordered',
        'canceled' => 'qty_canceled',
        default => 'qty',
    };
@endphp
<table width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;table-layout:fixed;border-collapse:collapse;font:14px/20px Arial,Helvetica,sans-serif;">
    <thead>
        <tr bgcolor="#f5f3f4" style="color:#45545c;">
            <th scope="col" width="62%" align="{{ $start }}" style="padding:8px;font-size:12px;">{{ __($labels . 'name') }}</th>
            <th scope="col" width="25%" align="{{ $end }}" style="padding:8px 3px;font-size:12px;">{{ __($labels . 'price') }}</th>
            <th scope="col" width="13%" align="{{ $end }}" style="padding:8px;font-size:12px;">{{ __($labels . 'qty') }}</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($document->items as $item)
            @php
                $sku = $item->sku;
                if (in_array($kind, ['created', 'canceled', 'invoiced'], true)) {
                    $orderItem = $kind === 'invoiced' ? $item->order_item : $item;
                    if ($orderItem && config('product_types.' . $orderItem->type . '.class')) {
                        $sku = $orderItem->getTypeInstance()->getOrderedItem($item)?->sku ?? $sku;
                    }
                }
                $unitPrice = in_array($priceDisplay, ['including_tax', 'both'], true) ? ($item->price_incl_tax ?? $item->price) : $item->price;
            @endphp
            <tr>
                <td valign="top" align="{{ $start }}" style="padding:12px 8px;border-bottom:1px solid #e4e2e3;overflow-wrap:anywhere;word-break:break-word;">
                    <strong style="color:#172d38;">{{ $item->name }}</strong>
                    @if (filled($sku))
                        <div style="margin-top:2px;font:12px/18px Arial,Helvetica,sans-serif;color:#52616a;word-break:break-all;">{{ __($labels . 'sku') }}: <span dir="ltr">{{ $sku }}</span></div>
                    @endif
                    @foreach ($item->additional['attributes'] ?? [] as $attribute)
                        <div style="font:13px/19px Arial,Helvetica,sans-serif;color:#485861;">
                            {{ $attribute['attribute_name'] }}:
                            @if (($attribute['attribute_type'] ?? null) === 'file' && filled($attribute['option_label']))
                                <a href="{{ url(Storage::url($attribute['option_label'])) }}" download="{{ File::basename($attribute['option_label']) }}" style="color:#911345;">{{ File::basename($attribute['option_label']) }}</a>
                            @else
                                {{ $attribute['option_label'] }}
                            @endif
                        </div>
                    @endforeach
                </td>
                <td valign="top" align="{{ $end }}" style="padding:12px 3px;border-bottom:1px solid #e4e2e3;overflow-wrap:anywhere;">
                    {{ core()->formatPrice($unitPrice, $currency) }}
                    @if ($priceDisplay === 'both')
                        <div style="font:12px/17px Arial,Helvetica,sans-serif;color:#52616a;">{{ __($labels . 'excl-tax') }} {{ core()->formatPrice($item->price, $currency) }}</div>
                    @endif
                </td>
                <td valign="top" align="{{ $end }}" style="padding:12px 8px;border-bottom:1px solid #e4e2e3;">{{ $item->{$quantityField} }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
