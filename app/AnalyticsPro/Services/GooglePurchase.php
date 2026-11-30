<?php
namespace App\AnalyticsPro\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Webkul\Sales\Models\Order;

/** Purchase context comes only from a server-authorized order placement or success page. */
final class GooglePurchase
{
    public function __construct(private Settings $settings, private GoogleJourney $journey, private GoogleTagPolicy $policy) {}

    public const PLACEMENT_ROUTES = [
        'shop.checkout.onepage.orders.store',
        'paypal.smart_button.capture_order',
        'paypal.standard.success',
    ];

    private function key(Request $request): string
    {
        return 'ap:purchase:'.hash_hmac('sha256', $this->settings->channel().'|'.$request->session()->getId(), (string) config('app.key'));
    }

    public static function eligibilityReason($order, bool $offline): string
    {
        if (in_array($order->status, ['canceled','cancelled','closed','fraud'], true)) return 'order-cancelled-closed-or-fraud';
        $total = (float) $order->grand_total;
        $invoiced = (float) $order->grand_total_invoiced;
        if (!is_finite($total) || !is_finite($invoiced) || $total < 0 || $invoiced < 0) return 'invalid-order-total';
        if ($offline && $order->payment?->method === 'cashondelivery') return 'eligible';
        if ($total <= 0) return 'zero-order-total';
        if (!$order->invoices()->exists()) return $order->payment?->method === 'cashondelivery' ? 'cod-not-enabled' : 'no-invoice';
        if (($order->invoices()->where('state','!=','paid')->exists() || $order->invoices()->whereNull('state')->exists())) return 'invoice-not-paid';
        // Bagisto stores amounts at four decimal places. Ignore binary float noise only.
        if (round($invoiced, 4) < round($total, 4)) return 'invoice-total-below-order-total';
        return 'eligible';
    }

    public static function eligible($order, bool $offline): bool
    {
        return self::eligibilityReason($order, $offline) === 'eligible';
    }

    /** An encrypted, short-lived fallback, issued only from the already-authorized success view. */
    public function contextToken(Request $request, $order): ?string
    {
        if (!$request->routeIs('shop.checkout.onepage.success') || !$this->journey->allowed($request)) return null;
        if ((int) $request->session()->get('order_id') !== (int) $order->id || $order->channel?->code !== $this->settings->channel()) return null;
        return Crypt::encryptString(json_encode(['id'=>(int) $order->id, 'binding'=>$this->key($request), 'expires'=>time()+3600], JSON_THROW_ON_ERROR));
    }

    private function recoverToken(Request $request, ?string $token): ?int
    {
        if (!$token || strlen($token) > 4096) return null;
        try {
            $data = json_decode(Crypt::decryptString($token), true, 16, JSON_THROW_ON_ERROR);
            if (!is_array($data) || !is_int($data['id'] ?? null) || $data['id'] <= 0 || !is_int($data['expires'] ?? null) || $data['expires'] <= time() || !is_string($data['binding'] ?? null) || !hash_equals($this->key($request), $data['binding'])) return null;
            return $data['id'];
        } catch (\Throwable) { return null; }
    }

    public function remember(Request $request, $order): void
    {
        if (! $request->routeIs('shop.checkout.onepage.success') || ! $this->journey->allowed($request)) return;
        if ((int) $request->session()->get('order_id') !== (int) $order->id || $order->channel?->code !== $this->settings->channel()) return;
        $this->storeContext($request, (int) $order->id);
    }

    /** Only called after a successful placement response, never from a client-supplied order ID. */
    public function rememberPlacement(Request $request, $order): void
    {
        if (!$request->routeIs(...self::PLACEMENT_ROUTES) || !$this->journey->allowed($request)) return;
        if (!in_array('order_id', (array) $request->session()->get('_flash.new', []), true)) return;
        if ((int) $request->session()->get('order_id') !== (int) $order->id || $order->channel?->code !== $this->settings->channel()) return;
        $this->storeContext($request, (int) $order->id);
    }

    private function storeContext(Request $request, int $id): void
    {
        if ($id <= 0) return;
        $context = ['id'=>$id, 'expires'=>time()+3600, 'created_at'=>microtime(true)];
        $request->session()->put('analytics_pro.google_purchase.'.$this->settings->channel(), $context);
        app(Recorder::class)->safe(fn () => Cache::put($this->key($request), $context, 3600));
    }

    private function contextId(Request $request): ?int
    {
        $session = $request->session()->get('analytics_pro.google_purchase.'.$this->settings->channel());
        $cache = null;
        try { $cache = Cache::get($this->key($request)); } catch (\Throwable) {}
        $valid = static fn ($c) => is_array($c) && is_int($c['id'] ?? null) && $c['id'] > 0 && ($c['expires'] ?? 0) > time();
        // The newest handoff survives an older concurrent request saving the session.
        if ($valid($cache) && (!$valid($session) || ($cache['created_at'] ?? 0) > ($session['created_at'] ?? 0))) return $cache['id'];
        if ($valid($session)) return $session['id'];
        // Existing releases stored a TTL-bound integer in the cache.
        return is_int($cache) && $cache > 0 ? $cache : null;
    }

    /** Opaque, first-party-only revision; no order number is exposed. */
    public function contextRevision(Request $request): ?string
    {
        if (!$this->journey->allowed($request) || !($id = $this->contextId($request))) return null;
        return hash_hmac('sha256', $this->key($request).'|'.$id, (string) config('app.key'));
    }

    /** Called at the point the real checkout controller has authorized the order. No journey-cache read. */
    public function prepareSuccess(Request $request, $order): array
    {
        $result = ['reason'=>'journey-disabled-or-opted-out','purchase'=>null,'context'=>null];
        if (! $this->journey->allowed($request)) return $result;
        if (! $request->routeIs('shop.checkout.onepage.success') || (int) $request->session()->get('order_id') !== (int) $order->id) {
            $result['reason'] = 'no-authorized-order-context';
            return $result;
        }
        if ($order->channel?->code !== $this->settings->channel()) {
            $result['reason'] = 'order-not-found-in-channel';
            return $result;
        }
        // Persist a session-bound context before doing any fallible payment inspection.
        $this->remember($request, $order);
        $result['context'] = $this->contextToken($request, $order);
        // Inspect the order the controller actually loaded, not an inferred order from a cache.
        return $this->inspectOrder($request, $order) + ['context'=>$result['context']];
    }

    public function inspect(Request $request, ?string $token = null): array
    {
        if (! $this->journey->allowed($request)) return ['reason'=>'journey-disabled-or-opted-out','purchase'=>null];
        // Prefer a valid token from this actual success page over a stale context from an older order.
        $id = $this->recoverToken($request, $token);
        if ($token !== null && !$id) return ['reason'=>'invalid-success-context','purchase'=>null];
        if (!$id) $id = $this->contextId($request);
        if (!is_int($id) || $id <= 0) return ['reason'=>'no-authorized-order-context','purchase'=>null];
        $order = Order::query()->with(['payment','channel','items'])->find($id);
        return $this->inspectOrder($request, $order);
    }

    private function inspectOrder(Request $request, $order): array
    {
        if (!$order || $order->channel?->code !== $this->settings->channel()) return ['reason'=>'order-not-found-in-channel','purchase'=>null];
        if (($reason = self::eligibilityReason($order, GoogleTagPolicy::flag($this->settings->get('offline_purchase')))) !== 'eligible') {
            return ['reason'=>$reason,'purchase'=>null];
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
        // Same decision as the tag state endpoint; worldwide does not require country detection.
        $ads = $this->policy->adsReason($request, $config) === 'ready';
        $ga4Pending = !$this->acknowledged($transaction, 'ga4');
        $adsPending = $ads && !$this->acknowledged($transaction, 'ads');
        return ['reason'=>($ga4Pending || $adsPending) ? 'eligible-pending' : 'already-dispatched', 'purchase'=>[
            'transaction_id'=>$transaction, 'currency'=>$currency, 'value'=>round(max(0, $merchandise), 4),
            'ads_value'=>round($value, 4), 'shipping'=>round($shipping, 4), 'tax'=>round($tax, 4), 'quantity'=>$quantity,
            'ga4'=>$ga4Pending, 'ads'=>$adsPending,
        ]];
    }

    public function pending(Request $request, ?string $token = null): ?array
    {
        return $this->inspect($request, $token)['purchase'];
    }

    private function deliveryKey(string $transaction, string $destination): string
    {
        return hash('sha256', 'analytics-pro-google-dispatched|'.$destination.'|'.$transaction);
    }

    private function acknowledged(string $transaction, string $destination): bool
    {
        return DB::table('analytics_pro_transaction_keys')->where('deduplication_key', $this->deliveryKey($transaction, $destination))->exists();
    }

    public function acknowledge(Request $request, string $transaction, array $destinations, ?string $token = null): void
    {
        $purchase = $this->pending($request, $token);
        if (! $purchase || ! hash_equals($purchase['transaction_id'], $transaction)) return;
        foreach (['ga4','ads'] as $destination) {
            if ($purchase[$destination] && in_array($destination, $destinations, true)) {
                DB::table('analytics_pro_transaction_keys')->insertOrIgnore(['deduplication_key'=>$this->deliveryKey($transaction, $destination)]);
            }
        }
    }
}
