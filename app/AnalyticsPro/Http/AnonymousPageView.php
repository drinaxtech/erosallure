<?php

namespace App\AnalyticsPro\Http;

use App\AnalyticsPro\Services\Settings;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/** Counts requests, not people. No session access, identifiers, URLs or external requests. */
final class AnonymousPageView
{
    public static function eligible(string $method, ?string $route, int $status, ?string $contentType, bool $prefetch = false): bool
    {
        return $method === 'GET'
            && $route !== null
            && str_starts_with($route, 'shop.')
            && ! str_starts_with($route, 'shop.api.')
            && ! str_starts_with($route, 'shop.analytics_pro.')
            && $route !== 'shop.appearance.preview'
            && $status === 200
            && strtolower(trim(explode(';', $contentType ?? '', 2)[0])) === 'text/html'
            && ! $prefetch;
    }

    public function handle(Request $request, Closure $next): Response
    {
        // Let the complete existing application handle the request first.
        $response = $next($request);

        try {
            $purpose = strtolower((string) $request->header('Sec-Purpose').' '.(string) $request->header('Purpose'));
            if (! self::eligible($request->method(), $request->route()?->getName(), $response->getStatusCode(), $response->headers->get('Content-Type'), str_contains($purpose, 'prefetch') || str_contains($purpose, 'prerender'))) {
                return $response;
            }
            $settings = app(Settings::class);
            $channel = $settings->channel();
            if ($channel === '') return $response;
            if ($request->route()?->getName() === 'shop.checkout.onepage.index' && $settings->automaticBehavior($channel)) {
                // A successful checkout page load is one occurrence; reloads count again.
                // No checkout-session tracking marker is created in aggregate mode.
                app(\App\AnalyticsPro\Services\AnonymousCounts::class)->record('begin_checkout', $channel);
            }
            if (! $settings->pageViewsEnabled($channel)) return $response;

            // One aggregate row per channel and day. The increment is atomic; never read-modify-write.
            $key = ['channel_code' => $channel, 'day' => now()->toDateString(), 'event_name' => 'page_view'];
            DB::table('analytics_pro_daily_counts')->insertOrIgnore($key + ['total' => 0]);
            DB::table('analytics_pro_daily_counts')->where($key)->increment('total');
        } catch (\Throwable $error) {
            // No page, customer, request, exception message or credentials in analytics logs.
            // Database errors must not change a successful storefront response.
            try { logger()->warning('AnalyticsPro anonymous page count skipped', ['exception' => get_class($error)]); } catch (\Throwable) {}
        }

        return $response;
    }
}
