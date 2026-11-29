<?php
namespace App\AnalyticsPro\Services;

final class Settings
{
    public function channel(): string
    {
        return (string) core()->getCurrentChannel()->code;
    }
    public function get(string $name, ?string $channel = null): mixed
    {
        return core()->getConfigData('analytics_pro.general.settings.'.$name, $channel ?? $this->channel());
    }
    public function enabled(?string $channel = null): bool
    {
        return (bool) $this->get('enabled', $channel);
    }
    public function behavior(?string $channel = null): bool
    {
        return $this->enabled($channel) && ! $this->automaticBehavior($channel) && (bool) $this->get('internal_enabled', $channel);
    }
    /** Aggregate mode takes precedence over the legacy opt-in mode. */
    public function automaticBehavior(?string $channel = null): bool
    {
        if (! $this->enabled($channel)) return false;
        $value = $this->get('anonymous_behavior', $channel);
        return $value === null || $value === true || $value === 1 || $value === '1';
    }
    public function trackingAvailable(?string $channel = null): bool
    {
        return $this->automaticBehavior($channel) || $this->behavior($channel);
    }
    public function canCollect(): bool
    {
        return $this->automaticBehavior() || $this->consented();
    }
    /** Anonymous daily page-request totals do not use a visitor consent receipt. */
    public function pageViewsEnabled(?string $channel = null): bool
    {
        if (! $this->enabled($channel)) return false;
        $value = $this->get('anonymous_page_views', $channel);
        return $value === null || $value === true || $value === 1 || $value === '1';
    }
    public function consented(): bool
    {
        if (! $this->behavior() || ! request()->hasSession()) return false;
        $receipt = request()->session()->get('analytics_pro.consent.'.$this->channel());
        if (! is_string($receipt)) return false;
        return \Illuminate\Support\Facades\DB::table('analytics_pro_consent')
            ->where('receipt', $receipt)->where('channel_code', $this->channel())
            ->where('analytics', true)->where('expires_at', '>', now())->exists();
    }
    public function externalAllowed(): bool
    {
        // This release is for a sensitive catalog. No admin setting overrides this lock.
        return false;
    }
}
