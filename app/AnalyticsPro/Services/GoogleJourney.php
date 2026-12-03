<?php
namespace App\AnalyticsPro\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Short-lived delivery buffer; never includes product IDs, titles, URLs or customer data. */
final class GoogleJourney
{
    public const EVENTS = ['view_item','view_item_list','select_item','add_to_cart','remove_from_cart','view_cart','begin_checkout','add_shipping_info','add_payment_info','search','add_to_wishlist'];
    private const TTL = 900;

    public function __construct(private GoogleTagPolicy $policy, private Settings $settings) {}

    public function allowed(Request $request): bool
    {
        if (! $request->hasSession() || ! config('app.key') || $this->policy->optOut($request)) return false;
        $config = $this->policy->configuration();
        return $config['enabled'] && $config['journeyEnabled'] && ($config['worldwideSitewide'] || ($config['usSitewide'] && $this->policy->usRegion($request)));
    }

    private function key(Request $request): string
    {
        return 'ap:journey:'.hash_hmac('sha256', $this->settings->channel().'|'.$request->session()->getId(), (string) config('app.key'));
    }

    private function change(Request $request, callable $callback): array
    {
        $key = $this->key($request);
        return Cache::lock($key.':lock', 5)->block(2, function () use ($key, $callback) {
            $buffer = Cache::get($key, []);
            $buffer = is_array($buffer) ? $buffer : [];
            $buffer = array_filter($buffer, fn ($entry) => is_array($entry) && ($entry['expires'] ?? 0) > time());
            $buffer = $callback($buffer);
            Cache::put($key, $buffer, self::TTL);
            return array_values($buffer);
        });
    }

    /** Only aggregate counts and verified monetary totals; never individual identifiers. */
    public static function aggregate(array $items, ?string $currency = null, ?float $value = null): array
    {
        $quantity = 0;
        foreach ($items as $item) {
            $qty = filter_var($item['quantity'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1, 'max_range'=>1000000]]);
            if ($qty !== false) $quantity += $qty;
        }
        $result = [];
        if ($quantity > 0 && $quantity <= 1000000) $result['quantity'] = $quantity;
        if (isset($result['quantity']) && $currency !== null && preg_match('/\A[A-Z]{3}\z/', $currency) && $value !== null && is_finite($value) && $value >= 0) {
            $result['currency'] = $currency;
            $result['value'] = round($value, 4);
        }
        return $result;
    }

    /** Preserve line quantities and actual net unit amounts without identifying the catalog item.
     *  All priced lines must reconcile to the authoritative merchandise total at currency precision.
     *  Never derive an artificial average unit price or invent a price for an unpriced impression.
     */
    public static function lines(array $items, array $aggregate): array
    {
        if (!$items || count($items) > 200 || !isset($aggregate['quantity'])) return [];
        $lines = []; $quantity = 0; $cents = 0; $priced = isset($aggregate['value'], $aggregate['currency']);
        foreach ($items as $item) {
            $qty = filter_var($item['quantity'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1, 'max_range'=>1000000]]);
            if ($qty === false) return [];
            $quantity += $qty;
            $line = ['quantity'=>$qty];
            $raw = $item['price'] ?? null;
            if (!is_numeric($raw) || !is_finite((float)$raw) || (float)$raw < 0 || (float)$raw > 100000000) $priced = false;
            else {
                $unit = (int) round((float)$raw * 100);
                $line['price'] = $unit / 100;
                $cents += $unit * $qty;
            }
            $lines[] = $line;
        }
        if ($quantity !== $aggregate['quantity']) return [];
        if (!$priced || $cents !== (int) round((float)($aggregate['value'] ?? 0) * 100)) {
            $lines = array_map(static fn ($line) => ['quantity'=>$line['quantity']], $lines);
        }
        return $lines;
    }

    /** Only known, non-identifying storefront groups. Never store raw Referer URLs. */
    public static function sourceGroup(?string $referrer, string $origin): ?string
    {
        if (!$referrer || !$origin) return null;
        $url = parse_url($referrer); $site = parse_url($origin);
        if (!is_array($url) || !is_array($site) || isset($url['user']) || isset($url['pass'])
            || !isset($url['scheme'],$url['host'],$site['scheme'],$site['host'])
            || strtolower($url['scheme']) !== strtolower($site['scheme'])
            || strtolower($url['host']) !== strtolower($site['host'])
            || ($url['port'] ?? null) !== ($site['port'] ?? null)) return null;
        return match (rtrim($url['path'] ?? '/', '/')) {
            '' => 'home', '/search' => 'search', '/checkout/cart' => 'cart',
            '/checkout/onepage' => 'checkout', '/checkout/onepage/success' => 'success',
            '/contact-us' => 'contact', default => null,
        };
    }

    public function enqueue(string $name, array $items = [], ?string $currency = null, ?float $value = null, array $context = [], ?string $checkoutKey = null): void
    {
        if (! in_array($name, self::EVENTS, true) || ! request()->routeIs('shop.*') || ! $this->allowed(request())) return;
        $request = request();
        $aggregate = self::aggregate($items, $currency, $value);
        if ($lines = self::lines($items, $aggregate)) $aggregate['lines'] = $lines;
        if (in_array($name, ['add_to_cart','remove_from_cart','view_item','view_item_list','select_item','view_cart','search'], true)) {
            $origin = self::sourceGroup($request->headers->get('Referer'), $request->getSchemeAndHttpHost());
            // Same-origin storefront actions may supply a coarse source group (never a URL or product ID).
            $hint = $request->headers->get('X-Analytics-Pro-Source-Group');
            if ($request->routeIs('shop.api.checkout.cart.store') && in_array($name,['add_to_cart','remove_from_cart'],true)
                && in_array($hint,['home','contact','checkout','success','cart','search','product','category','catalog','other'],true)) $origin = $hint;
            if ($origin !== null) $aggregate['sourceGroup'] = $origin;
        }
        // Only fixed, non-identifying list / fulfillment / payment labels are allowed.
        if (in_array($name,['view_item_list','select_item'],true) && in_array($context['item_list_id'] ?? null,['category','search','other'],true)) $aggregate['listKind'] = $context['item_list_id'];
        if ($name === 'add_shipping_info' && ($context['shipping_tier'] ?? null) === 'free_free') $aggregate['shippingTier'] = 'Free shipping';
        if ($name === 'add_payment_info' && in_array($context['payment_type'] ?? null,['cashondelivery','paypal_smart_button','paypal_standard','moneytransfer'],true)) $aggregate['paymentType'] = $context['payment_type'];
        // Separate from the journey buffer: ACK removal must not reset the checkout guard.
        $dedup = $name === 'begin_checkout' && $checkoutKey !== null
            ? $this->key($request).':checkout:'.hash_hmac('sha256', $checkoutKey, (string)config('app.key')) : null;
        $write = function () use ($request, $name, $aggregate, $dedup) {
            app(Recorder::class)->safe(function () use ($request, $name, $aggregate, $dedup) {
                // All changes share the same session buffer lock. Mark only after the enqueue succeeds.
                $key = $this->key($request);
                Cache::lock($key.':lock',5)->block(2,function () use ($key,$name,$aggregate,$dedup) {
                    if ($dedup !== null && Cache::get($dedup)) return;
                    $buffer = Cache::get($key, []);
                    $buffer = is_array($buffer) ? $buffer : [];
                    $buffer = array_filter($buffer, fn ($entry) => is_array($entry) && ($entry['expires'] ?? 0) > time());
                    $id = (string) Str::uuid();
                    $buffer[$id] = ['id'=>$id, 'name'=>$name, 'expires'=>time()+self::TTL] + $aggregate;
                    $saved = Cache::put($key,array_slice($buffer,-100,null,true),self::TTL);
                    if ($saved !== false && $dedup !== null) Cache::put($dedup,true,1800);
                });
            });
        };
        if (DB::transactionLevel() > 0) DB::afterCommit($write); else $write();
    }

    public function pending(Request $request, array $acknowledged): array
    {
        if (! $this->allowed($request)) return [];
        return $this->change($request, function ($buffer) use ($acknowledged) {
            foreach ($acknowledged as $id) unset($buffer[$id]);
            return $buffer;
        });
    }
}
