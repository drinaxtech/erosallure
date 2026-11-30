<?php
namespace App\AnalyticsPro\Services;

/** Restricted, analytics-only Google Tag Manager eligibility. Never authorizes commerce uploads. */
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
        return ['configured'=>$configured,'enabled'=>$enabled,'pages'=>$pages,'container'=>$enabled ? $id : null];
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
