@php
    $channel = core()->getCurrentChannel();
    $logoUrl = $channel->logo_url;
    $supportEmail = core()->getContactEmailDetails()['email'];
    $rtl = core()->getCurrentLocale()?->direction === 'rtl';
@endphp
<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="x-apple-disable-message-reformatting">
        <title>{{ $title ?? $channel->name }}</title>
        <style>
            @media only screen and (max-width: 540px) {
                .mail-page { padding: 10px 4px !important; }
                .mail-pad { padding-left: 16px !important; padding-right: 16px !important; }
                .mail-title { font-size: 26px !important; line-height: 32px !important; }
                .mail-detail { display: block !important; width: auto !important; padding-left: 0 !important; padding-right: 0 !important; }
            }
        </style>
    </head>
    <body style="margin:0;padding:0;background-color:#f5f2f2;color:#172d38;font-family:Arial,Helvetica,sans-serif;-webkit-text-size-adjust:100%;">
        @isset($title)
            <div aria-hidden="true" style="display:none;max-height:0;max-width:0;overflow:hidden;opacity:0;mso-hide:all;">{{ $title }}</div>
        @endisset
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#f5f2f2">
            <tr>
                <td class="mail-page" align="center" style="padding:24px 10px;">
                    <!--[if mso]><table role="presentation" width="640" cellpadding="0" cellspacing="0" border="0"><tr><td><![endif]-->
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#ffffff" style="width:100%;max-width:640px;border:1px solid #e1dddd;border-top:4px solid #a51550;border-radius:6px;">
                        <tr>
                            <td class="mail-pad" align="{{ $rtl ? 'right' : 'left' }}" style="padding:22px 32px 20px;border-bottom:1px solid #e7e3e4;">
                                <a href="{{ route('shop.home.index') }}" style="color:#172d38;font:700 19px Arial,Helvetica,sans-serif;text-decoration:none;">
                                    <img src="{{ $logoUrl ? url($logoUrl) : asset('erosallure/brand/logo.png') }}" width="150" alt="{{ $channel->logo_alt ?: ($logoUrl ? $channel->name : 'ErosAllure') }}" style="display:block;width:150px;max-width:100%;height:auto;border:0;">
                                </a>
                            </td>
                        </tr>
                        <tr>
                            <td class="mail-pad" align="{{ $rtl ? 'right' : 'left' }}" style="padding:26px 32px 24px;font:15px/23px Arial,Helvetica,sans-serif;color:#273b45;">
                                {{ $slot }}
                            </td>
                        </tr>
                        <tr>
                            <td class="mail-pad" align="{{ $rtl ? 'right' : 'left' }}" bgcolor="#faf8f8" style="padding:18px 32px;border-top:1px solid #e7e3e4;font:13px/20px Arial,Helvetica,sans-serif;color:#495a63;">
                                @lang('shop::app.emails.thanks', [
                                    'link' => e('mailto:' . $supportEmail),
                                    'email' => e($supportEmail),
                                    'style' => 'color:#911345;text-decoration:underline;',
                                ])
                            </td>
                        </tr>
                    </table>
                    <!--[if mso]></td></tr></table><![endif]-->
                </td>
            </tr>
        </table>
    </body>
</html>
