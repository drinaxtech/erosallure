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

    public function enqueue(string $name, array $items = [], ?string $currency = null, ?float $value = null): void
    {
        if (! in_array($name, self::EVENTS, true) || ! request()->routeIs('shop.*') || ! $this->allowed(request())) return;
        $request = request();
        $aggregate = self::aggregate($items, $currency, $value);
        $write = function () use ($request, $name, $aggregate) {
            app(Recorder::class)->safe(function () use ($request, $name, $aggregate) {
                $this->change($request, function ($buffer) use ($name, $aggregate) {
                    $id = (string) Str::uuid();
                    $buffer[$id] = ['id'=>$id, 'name'=>$name, 'expires'=>time()+self::TTL] + $aggregate;
                    return array_slice($buffer, -100, null, true);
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
