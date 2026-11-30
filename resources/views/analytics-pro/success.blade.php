@php
    $analyticsProSuccessContext = null;
    if (isset($order)) {
        app(\App\AnalyticsPro\Services\Recorder::class)->safe(function () use ($order) {
            // Reconcile immediately even if the queue worker is stopped; persistent deduplication makes retries safe.
            app(\App\AnalyticsPro\Services\Commerce::class)->order((int) $order->id);
        });
        app(\App\AnalyticsPro\Services\Recorder::class)->safe(function () use ($order, &$analyticsProSuccessContext) {
            $purchase = app(\App\AnalyticsPro\Services\GooglePurchase::class);
            $purchase->remember(request(), $order);
            $analyticsProSuccessContext = $purchase->contextToken(request(), $order);
        });
        app(\App\AnalyticsPro\Services\Recorder::class)->safe(function () use ($order) {
            \App\Providers\AnalyticsProServiceProvider::scheduleSale('order', (int) $order->id, $order->channel?->code);
        });
    }
@endphp

{{-- This page is order-specific and must never be full-page cached. No raw order ID or customer data. --}}
@if ($analyticsProSuccessContext)
    <span hidden data-ap-google-success-context="{{ $analyticsProSuccessContext }}"></span>
@endif
