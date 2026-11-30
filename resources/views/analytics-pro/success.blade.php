@php
    if (isset($order)) {
        app(\App\AnalyticsPro\Services\Recorder::class)->safe(function () use ($order) {
            // Reconcile immediately even if the queue worker is stopped; persistent deduplication makes retries safe.
            app(\App\AnalyticsPro\Services\Commerce::class)->order((int) $order->id);
        });
        app(\App\AnalyticsPro\Services\Recorder::class)->safe(function () use ($order) {
            app(\App\AnalyticsPro\Services\GooglePurchase::class)->remember(request(), $order);
        });
        app(\App\AnalyticsPro\Services\Recorder::class)->safe(function () use ($order) {
            \App\Providers\AnalyticsProServiceProvider::scheduleSale('order', (int) $order->id, $order->channel?->code);
        });
    }
@endphp
