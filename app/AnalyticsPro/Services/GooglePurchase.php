<?php
namespace App\AnalyticsPro\Services;

/** Optional standard conversion trigger; no customer or product details leave this service. */
final class GooglePurchase
{
    private const KEY = 'analytics_pro.google_purchase';

    public function __construct(private Settings $settings, private GoogleTagPolicy $policy) {}

    public function enabled(string $channel): bool
    {
        $read = fn ($field) => core()->getConfigData('analytics_pro.integrations.google_ads.'.$field, $channel);
        return $this->settings->enabled($channel)
            && GoogleTagPolicy::flag($read('standard_purchase_enabled'))
            && preg_match('/\AAW-[0-9]+\z/', (string) $read('conversion_id')) === 1
            && preg_match('/\A[A-Za-z0-9_-]{1,128}\z/', (string) $read('purchase_label')) === 1;
    }

    /** Same paid/COD recognition rule as the first-party Commerce service. */
    public function eligible($order, string $channel): bool
    {
        if (in_array($order->status, ['canceled','cancelled','closed','fraud'], true)) return false;
        return ((float) $order->grand_total > 0
            && (float) $order->grand_total_invoiced >= (float) $order->grand_total
            && ! $order->invoices()->where('state','!=','paid')->exists())
            || ($order->payment?->method === 'cashondelivery'
                && GoogleTagPolicy::flag($this->settings->get('offline_purchase', $channel)));
    }

    /** Called only from the authorized Bagisto order-success view, never from public input. */
    public function remember($order, $request): void
    {
        if (! $request->routeIs('shop.checkout.onepage.success') || ! $request->hasSession()) return;
        $session = $request->session();
        $session->forget(self::KEY);
        $channel = $this->settings->channel();
        $cfg = $this->policy->configuration();
        if (! $cfg['enabled'] || ! $cfg['usSitewide'] || ! $this->policy->usRegion($request)
            || $this->policy->optOut($request) || $order->channel?->code !== $channel
            || ! $this->enabled($channel) || ! $this->eligible($order, $channel)) return;
        // The success controller must have resolved this very order using the current session.
        if ((int) $session->get('order_id') !== (int) $order->id || ! $order->id) return;
        $key = (string) config('app.key');
        if ($key === '') return;
        $transaction = hash_hmac('sha256', 'analytics-pro-purchase|'.$channel.'|'.$order->id, $key);
        $session->put(self::KEY, ['transaction'=>$transaction, 'channel'=>$channel, 'expires'=>time()+600]);
    }

    public function pending($request): ?string
    {
        $channel = $this->settings->channel();
        if ($request->query('page') !== 'success' || ! $this->enabled($channel)) return null;
        $data = $request->session()->get(self::KEY);
        if (!is_array($data) || ($data['channel']??null)!==$channel || ($data['expires']??0)<=time()) return null;
        $id = $data['transaction']??null;
        return is_string($id) && preg_match('/\A[a-f0-9]{64}\z/', $id) === 1 ? $id : null;
    }
}
