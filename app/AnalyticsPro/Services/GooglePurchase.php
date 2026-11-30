<?php
namespace App\AnalyticsPro\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Webkul\Sales\Models\Order;

/** Purchase context comes exclusively from the server-authorized success page. */
final class GooglePurchase
{
    public function __construct(private Settings $settings, private GoogleJourney $journey, private GoogleTagPolicy $policy) {}

    private function key(Request $request): string
    {
        return 'ap:purchase:'.hash_hmac('sha256', $this->settings->channel().'|'.$request->session()->getId(), (string) config('app.key'));
    }

    public static function eligible($order, bool $offline): bool
    {
        return ! in_array($order->status, ['canceled','cancelled','closed','fraud'], true)
            && (((float) $order->grand_total > 0 && (float) $order->grand_total_invoiced >= (float) $order->grand_total && $order->invoices()->exists() && ! $order->invoices()->where('state','!=','paid')->exists())
                || ($offline && $order->payment?->method === 'cashondelivery'));
    }

    public function remember(Request $request, $order): void
    {
        if (! $request->routeIs('shop.checkout.onepage.success') || ! $this->journey->allowed($request)) return;
        if ((int) $request->session()->get('order_id') !== (int) $order->id || $order->channel?->code !== $this->settings->channel()) return;
        $request->session()->put('analytics_pro.google_purchase.'.$this->settings->channel(), ['id'=>(int) $order->id, 'expires'=>time()+3600]);
        // Session is the authoritative fallback if the cache is lost or unavailable.
        app(Recorder::class)->safe(fn () => Cache::put($this->key($request), (int) $order->id, 3600));
    }

    public function inspect(Request $request): array
    {
        if (! $this->journey->allowed($request)) return ['reason'=>'journey-disabled-or-opted-out','purchase'=>null];
        $context = $request->session()->get('analytics_pro.google_purchase.'.$this->settings->channel());
        $id = is_array($context) && ($context['expires'] ?? 0) > time() ? ($context['id'] ?? null) : null;
        if (!$id) $id = Cache::get($this->key($request));
        if (!is_int($id) || $id <= 0) return ['reason'=>'no-authorized-order-context','purchase'=>null];
        $order = Order::query()->with(['payment','channel','items'])->find($id);
        if (!$order || $order->channel?->code !== $this->settings->channel()) return ['reason'=>'order-not-found-in-channel','purchase'=>null];
        if (!self::eligible($order, (bool) $this->settings->get('offline_purchase'))) {
            return ['reason'=>'order-not-eligible-paid-invoice-or-enabled-cod-required','purchase'=>null];
        }
        $currency = (string) $order->order_currency_code;
        $value = (float) $order->grand_total;
        if (! preg_match('/\A[A-Z]{3}\z/', $currency) || ! is_finite($value) || $value < 0) return ['reason'=>'invalid-order-money','purchase'=>null];
        $items = [];
        foreach ($order->items as $item) $items[] = ['quantity'=>(int) $item->qty_ordered];
        $quantity = GoogleJourney::aggregate($items)['quantity'] ?? 0;
        $shipping = (float) $order->shipping_amount;
        $tax = (float) $order->tax_amount;
        $merchandise = $value - $shipping - $tax;
        if (!$quantity || !is_finite($shipping) || !is_finite($tax) || $shipping < 0 || $tax < 0 || $merchandise < -0.0001) return ['reason'=>'invalid-order-breakdown','purchase'=>null];
        $transaction = hash_hmac('sha256', 'analytics-pro|'.$this->settings->channel().'|'.$order->increment_id, (string) config('app.key'));
        $config = $this->policy->configuration();
        // Maintain existing US-only Ads permission; GA4 journey is independently configured.
        $ads = $config['adsEnabled'] && $config['usSitewide'] && $this->policy->usRegion($request);
        $ga4Pending = !$this->acknowledged($transaction, 'ga4');
        $adsPending = $ads && !$this->acknowledged($transaction, 'ads');
        return ['reason'=>($ga4Pending || $adsPending) ? 'eligible-pending' : 'already-dispatched', 'purchase'=>[
            'transaction_id'=>$transaction, 'currency'=>$currency, 'value'=>round(max(0, $merchandise), 4),
            'ads_value'=>round($value, 4), 'shipping'=>round($shipping, 4), 'tax'=>round($tax, 4), 'quantity'=>$quantity,
            'ga4'=>$ga4Pending, 'ads'=>$adsPending,
        ]];
    }

    public function pending(Request $request): ?array
    {
        return $this->inspect($request)['purchase'];
    }

    private function deliveryKey(string $transaction, string $destination): string
    {
        return hash('sha256', 'analytics-pro-google-dispatched|'.$destination.'|'.$transaction);
    }

    private function acknowledged(string $transaction, string $destination): bool
    {
        return DB::table('analytics_pro_transaction_keys')->where('deduplication_key', $this->deliveryKey($transaction, $destination))->exists();
    }

    public function acknowledge(Request $request, string $transaction, array $destinations): void
    {
        $purchase = $this->pending($request);
        if (! $purchase || ! hash_equals($purchase['transaction_id'], $transaction)) return;
        foreach (['ga4','ads'] as $destination) {
            if ($purchase[$destination] && in_array($destination, $destinations, true)) {
                DB::table('analytics_pro_transaction_keys')->insertOrIgnore(['deduplication_key'=>$this->deliveryKey($transaction, $destination)]);
            }
        }
    }
}
