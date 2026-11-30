<?php
namespace App\AnalyticsPro\Services;

/** Google measurement eligibility; never exports individual catalog selections. */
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
        $ga = core()->getConfigData('analytics_pro.integrations.ga4.measurement_id', $channel);
        $ads = core()->getConfigData('analytics_pro.integrations.google_ads.conversion_id', $channel);
        $label = core()->getConfigData('analytics_pro.integrations.google_ads.purchase_label', $channel);
        $adsSwitchEnabled = self::flag(core()->getConfigData('analytics_pro.integrations.google_ads.standard_purchase_enabled', $channel));
        $adsIdValid = is_string($ads) && preg_match('/\AAW-[0-9]+\z/', $ads) === 1;
        $adsLabelValid = is_string($label) && preg_match('/\A[A-Za-z0-9_-]{1,128}\z/', $label) === 1;
        $adsEnabled = $adsSwitchEnabled && $adsIdValid && $adsLabelValid;
        $worldwide = $read('worldwide_sitewide');
        $worldwide = $worldwide === null || self::flag($worldwide);
        $us = self::flag($read('us_sitewide'));
        $direct = ($worldwide || $us) && self::flag($read('direct_google'));
        $id = $read('container_id');
        $configured = $direct ? (is_string($ga) && preg_match('/\AG-[A-Z0-9]{1,32}\z/', $ga) === 1) : self::validContainer($id);
        $enabled = $configured && $this->settings->enabled($channel) && self::flag($read('live_enabled'));
        $pages = [];
        if ($enabled) {
            foreach (self::ROUTES as $key => $name) {
                if (self::flag($read('reviewed_'.$key))) $pages[$key] = route($name, [], false);
            }
        }
        return ['configured'=>$configured,'enabled'=>$enabled,'pages'=>$pages,'container'=>$enabled && !$direct ? $id : null,
            'directGoogle'=>$direct,'measurementId'=>$enabled && $direct ? $ga : null,'adsEnabled'=>(bool) $adsEnabled,
            'adsSwitchEnabled'=>$adsSwitchEnabled,'adsIdValid'=>$adsIdValid,'adsLabelValid'=>$adsLabelValid,
            'adsId'=>$adsEnabled ? $ads : null,'adsLabel'=>$adsEnabled ? $label : null,
            'journeyEnabled'=>self::flag($read('journey_enabled')),
            'usSitewide'=>$us,'worldwideSitewide'=>$worldwide];
    }

    /** A single decision for tag initialization, purchase preparation and acknowledgment. */
    public function adsReason($request, array $config, ?bool $regionUS = null): string
    {
        if (!$config['adsSwitchEnabled']) return 'ads-switch-disabled';
        if (!$config['adsIdValid']) return 'ads-conversion-id-invalid';
        if (!$config['adsLabelValid']) return 'ads-purchase-label-invalid';
        if (!$config['enabled'] || !$config['journeyEnabled'] || $this->optOut($request)) return 'journey-not-authorized';
        // Worldwide mode takes precedence. Country verification is only for optional US-only mode.
        if ($config['worldwideSitewide']) return 'ready';
        if (!$config['usSitewide']) return 'sitewide-mode-disabled';
        if (!($regionUS ?? $this->usRegion($request))) return 'us-region-unverified';
        return 'ready';
    }

    public function usRegion($request): bool
    {
        $header = (string) config('analytics_pro_google.trusted_country_header', '');
        if ($header === '') return false;
        $country = $request->headers->get($header);
        return is_string($country) && strtoupper(trim($country)) === 'US';
    }

    public function optOut($request): bool
    {
        $receipt = $request->session()->get($this->receiptKey());
        return $request->headers->get('Sec-GPC') === '1'
            || $request->headers->get('DNT') === '1'
            || (is_array($receipt) && ($receipt['granted'] ?? null) === false && ($receipt['expires'] ?? 0) > time());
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
