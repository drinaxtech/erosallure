<?php
/** Read-only purchase diagnostic for an existing order. Run from the Laravel project root. */
if (PHP_SAPI !== 'cli') exit(1);
if ($argc !== 2 || trim($argv[1]) === '') {
    fwrite(STDERR, "Usage: php docs/analytics-pro-v1.7.4-diagnose.php ORDER_NUMBER\n");
    exit(1);
}
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
try {
    $order = \Webkul\Sales\Models\Order::query()->with(['payment','channel','items'])->where('increment_id', $argv[1])->first();
    if (!$order) {fwrite(STDERR, "Order not found. Use the increment/order number from Admin, not the numeric database ID.\n");exit(2);}
    $channel = $order->channel?->code;
    if (!$channel) {fwrite(STDERR, "Order channel is missing.\n");exit(2);}
    $settings = app(\App\AnalyticsPro\Services\Settings::class);
    $flag = [\App\AnalyticsPro\Services\GoogleTagPolicy::class, 'flag'];
    $read = fn($provider,$key) => core()->getConfigData('analytics_pro.integrations.'.$provider.'.'.$key, $channel);
    $offline = $flag($settings->get('offline_purchase', $channel));
    $reason = \App\AnalyticsPro\Services\GooglePurchase::eligibilityReason($order,$offline);
    $transaction = hash_hmac('sha256','analytics-pro|'.$channel.'|'.$order->increment_id,(string) config('app.key'));
    $ack = fn($destination) => \Illuminate\Support\Facades\DB::table('analytics_pro_transaction_keys')->where('deduplication_key', hash('sha256','analytics-pro-google-dispatched|'.$destination.'|'.$transaction))->exists();
    $total = (float) $order->grand_total;
    $tax = (float) $order->tax_amount;
    $shipping = (float) $order->shipping_amount;
    $worldwideSetting = $read('gtm','worldwide_sitewide');
    $worldwide = $worldwideSetting === null || $flag($worldwideSetting);
    $adsId = $read('google_ads','conversion_id');
    $adsLabel = $read('google_ads','purchase_label');
    $validAds = is_string($adsId) && preg_match('/\AAW-[0-9]+\z/', $adsId) && is_string($adsLabel) && preg_match('/\A[A-Za-z0-9_-]{1,128}\z/', $adsLabel);
    $summary = [
        'order_status'=>$order->status,
        'payment_method'=>$order->payment?->method,
        'currency'=>$order->order_currency_code,
        'quantity'=>(int)$order->items->sum('qty_ordered'),
        'subtotal'=>(float)$order->sub_total,
        'discount'=>(float)$order->discount_amount,
        'shipping'=>$shipping,'tax'=>$tax,
        'ga4_merchandise_value'=>round($total-$shipping-$tax,4),
        'ads_order_total'=>$total,
        'grand_total_invoiced'=>(float)$order->grand_total_invoiced,
        'invoice_count'=>$order->invoices()->count(),
        'paid_invoice_count'=>$order->invoices()->where('state','paid')->count(),
        'paid_invoice_total'=>(float)$order->invoices()->where('state','paid')->sum('grand_total'),
        'eligibility_reason'=>$reason,
        'ga4_previously_acknowledged'=>$ack('ga4'),
        'ads_previously_acknowledged'=>$ack('ads'),
        'analytics_enabled'=>$settings->enabled($channel),
        'google_enabled'=>$flag($read('gtm','live_enabled')),
        'google_journey_enabled'=>$flag($read('gtm','journey_enabled')),
        'direct_google'=>$flag($read('gtm','direct_google')),
        'ads_purchase_enabled'=>$flag($read('google_ads','standard_purchase_enabled')),
        'ads_id_label_valid'=>(bool)$validAds,
        'worldwide_mode_enabled'=>$worldwide,
        'ads_scope'=>$worldwide?'worldwide':($flag($read('gtm','us_sitewide'))?'us':'disabled'),
        'country_header_required_for_ads'=>!$worldwide && $flag($read('gtm','us_sitewide')),
        'us_mode_enabled'=>$flag($read('gtm','us_sitewide')),
        'trusted_country_header_configured'=>(string)config('analytics_pro_google.trusted_country_header','')!=='',
        'offline_purchase_enabled'=>$offline,
        'note'=>'Acknowledged means previously queued by adapter, not confirmed Google receipt. Worldwide mode does not require country verification. US-only mode requires a trusted header on the browser request.'
    ];
    echo json_encode($summary,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),PHP_EOL;
} catch (\Throwable $e) {
    fwrite(STDERR, 'Diagnostic failed: '.get_class($e).PHP_EOL);exit(3);
}
