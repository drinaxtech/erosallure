<?php
namespace App\AnalyticsPro\Services;

/** Google measurement eligibility; no automatic detailed commerce exports. */
final class GoogleTagPolicy
{
    public const ROUTES = ['home' => 'shop.home.index', 'contact' => 'shop.home.contact_us'];
    public function __construct(private Settings $settings) {}

    public static function flag(mixed $value): bool
    {
        return in_array($value, [true, 1, '1'], true);
    }

    public static function validContainer(mixed $id): bool
    {
        return is_string($id) && preg_match('/\AGTM-[A-Z0-9]{1,32}\z/', $id) === 1;
    }

    public function configuration(): array
    {
        $channel = $this->settings->channel();
        $read = fn (string $key) => core()->getConfigData('analytics_pro.integrations.gtm.'.$key, $channel);
        $id = $read('container_id');
        $configured = self::validContainer($id);
        $enabled = $configured && $this->settings->enabled($channel) && self::flag($read('live_enabled'));
        $pages = [];
        if ($enabled) {
            foreach (self::ROUTES as $key => $name) {
                if (self::flag($read('reviewed_'.$key))) $pages[$key] = route($name, [], false);
            }
        }
        // Worldwide is the default for this release unless explicitly disabled.
        // The master switches and all privacy signals continue to apply.
        $worldwide = $read('worldwide_sitewide');
        $worldwide = $worldwide === null || self::flag($worldwide);
        return ['configured'=>$configured,'enabled'=>$enabled,'pages'=>$pages,'container'=>$enabled ? $id : null,
            'usSitewide'=>self::flag($read('us_sitewide')), 'worldwideSitewide'=>$worldwide];
    }

    /** The operator must configure a trusted edge that strips client-supplied country headers. */
    public function usRegion($request): bool
    {
        $header = (string) config('analytics_pro_google.trusted_country_header', '');
        if ($header === '') return false;
        $country = $request->headers->get($header);
        return is_string($country) && strtoupper(trim($country)) === 'US';
    }

    public function optOut($request): bool
    {
        // Preserve an existing explicit rejection even if the deployment mode changes.
        $receipt = $request->session()->get($this->receiptKey());
        return $request->headers->get('Sec-GPC') === '1'
            || $request->headers->get('DNT') === '1'
            || (is_array($receipt) && ($receipt['granted'] ?? null) === false
                && ($receipt['expires'] ?? 0) > time());
    }

    public function receiptKey(): string
    {
        return 'analytics_pro.google_tag_consent.'.$this->settings->channel();
    }

    public function decision($session, ?string $container): ?bool
    {
        $receipt = $session->get($this->receiptKey());
        if (!is_array($receipt) || !$container || ($receipt['container'] ?? null) !== $container
            || ($receipt['expires'] ?? 0) <= time() || !is_bool($receipt['granted'] ?? null)) return null;
        return $receipt['granted'];
    }
}
