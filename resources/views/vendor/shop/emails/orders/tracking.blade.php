@php
    $trackingNumber = trim((string) $document->track_number);
    $carrier = trim((string) $document->carrier_title);
@endphp
@if ($trackingNumber !== '' || $carrier !== '')
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
        <tr>
            <td bgcolor="#fcf3f6" style="padding:16px 18px;border-{{ $start }}:3px solid #a51550;font:14px/21px Arial,Helvetica,sans-serif;color:#273b45;">
                @if ($trackingNumber !== '')
                    <p style="margin:0;font-weight:bold;">{{ __('shop::app.customers.account.orders.view.shipments.tracking-number') }} &middot; <a href="https://www.17track.net/" style="color:#911345;">17TRACK</a></p>
                    <p dir="ltr" align="{{ $start }}" style="margin:2px 0 0;font:15px/22px 'Courier New',monospace;word-break:break-all;">{{ $trackingNumber }}</p>
                @endif
                @if ($carrier !== '')
                    <p style="margin:3px 0 0;">{{ __($labels . 'carrier') }}: {{ $carrier }}</p>
                @endif
                @if ($trackingNumber !== '')
                    <table role="presentation" cellpadding="0" cellspacing="0" border="0">
                        <tr>
                            <td style="padding-top:12px;">
                                <a href="https://t.17track.net/en#nums={{ rawurlencode($trackingNumber) }}" style="display:inline-block;background-color:#8f1243;border:solid #8f1243;border-width:10px 16px;border-radius:4px;font:700 14px/20px Arial,Helvetica,sans-serif;color:#ffffff;text-decoration:none;">{{ __($labels . 'track-shipment') }}</a>
                            </td>
                        </tr>
                    </table>
                @endif
            </td>
        </tr>
        <tr><td height="20" style="height:20px;font-size:1px;line-height:1px;">&nbsp;</td></tr>
    </table>
@endif
