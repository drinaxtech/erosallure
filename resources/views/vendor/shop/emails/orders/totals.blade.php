@php
    $amounts = ['subtotal' => ['sub_total', 'display_subtotal']];
    if ($order->shipping_address) {
        $amounts['shipping-handling'] = ['shipping_amount', 'display_shipping_amount'];
    }

    $rows = [];
    foreach ($amounts as $label => [$field, $setting]) {
        $mode = core()->getConfigData('sales.taxes.sales.' . $setting);
        $excluding = $document->{$field};
        $including = $document->{$field . '_incl_tax'} ?? $excluding;
        if ($mode === 'both') {
            $rows[] = [__($labels . $label . '-excl-tax'), $excluding];
            $rows[] = [__($labels . $label . '-incl-tax'), $including];
        } else {
            $rows[] = [__($labels . $label), $mode === 'including_tax' ? $including : $excluding];
        }
    }

    $rows[] = [__($labels . 'tax'), $document->tax_amount];
    if ($document->discount_amount > 0) {
        $rows[] = [__($labels . 'discount'), -$document->discount_amount];
    }
    if ($kind === 'refunded') {
        $refundLabels = 'shop::app.customers.account.orders.view.refunds.';
        if ($document->adjustment_refund > 0) {
            $rows[] = [__($refundLabels . 'adjustment-refund'), $document->adjustment_refund];
        }
        if ($document->adjustment_fee > 0) {
            $rows[] = [__($refundLabels . 'adjustment-fee'), -$document->adjustment_fee];
        }
    }
@endphp
<table width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;border-collapse:collapse;font:14px/20px Arial,Helvetica,sans-serif;">
    <tbody>
        @foreach ($rows as [$label, $amount])
            <tr>
                <th scope="row" align="{{ $start }}" style="padding:5px 8px;font-weight:normal;color:#485861;">{{ $label }}</th>
                <td align="{{ $end }}" style="padding:5px 8px;">{{ core()->formatPrice($amount, $currency) }}</td>
            </tr>
        @endforeach
        <tr bgcolor="#f5f0f2" style="color:#35212c;">
            <th scope="row" align="{{ $start }}" style="padding:12px 8px;border-top:1px solid #decfd5;font-size:16px;">{{ __($labels . 'grand-total') }}</th>
            <td align="{{ $end }}" style="padding:12px 8px;border-top:1px solid #decfd5;font-size:16px;font-weight:bold;">{{ core()->formatPrice($document->grand_total, $currency) }}</td>
        </tr>
    </tbody>
</table>
