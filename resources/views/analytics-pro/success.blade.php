@php
    if (isset($order)) {
        app(\App\AnalyticsPro\Services\Recorder::class)->safe(function () use ($order) {
            \App\Providers\AnalyticsProServiceProvider::scheduleSale('order', (int) $order->id, $order->channel?->code);
        });
    }
@endphp
