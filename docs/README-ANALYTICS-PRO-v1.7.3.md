# Analytics Pro 1.7.3 — independent purchase delivery

Baseline: `8c332952b447c2367c91c8c3c7425bb263bb4b11`. Upgrade from v1.7.2. Only changed/new files. No migration or asset build. No deployment performed.

## What the capture establishes

The November 30 third Tag Assistant export contains 97 messages, 22 outbound GA4 hits and no purchase or Google Ads conversion. Six page views on five page groups; one extra page view. The successful checkout group now contains add_to_cart, begin_checkout, add_shipping_info and add_payment_info: each has USD 18.30, one aggregate item at 18.30. The success group contains only a page_view. Ads diagnostic is CONVERSION_PENDING. This verifies consistency of the cart values, not the actual charged order total, payment state or invoice. Enhanced Measurement still generated form_start and scroll. Product IDs intentionally remain first-party. The JSON does not expose the application's purchase endpoint response or invoice status, so the precise live blocker is not proven.

## What changes

- Actual `OnepageController::success()` prepares purchase from its server-authorized order; not dependent on view-render hook, event worker, or journey-buffer retrieval. A private no-store response carries a minimized snapshot; the adapter removes its marker before initializing the Google tag. The session-bound encrypted context is retained for retries. Existing internal reconciliation is unchanged.
- Independent CSRF-protected POST `/analytics-pro/google-tag/purchase` fetches and acknowledges the purchase without acquiring a behavioral-cache lock. The new browser uses `behavior_only` on the old journey endpoint; older clients retain the existing endpoint contract. The two paths have independent error status. Actual checkout operations are not altered.
- Invalid supplied context cannot fall back to a stale order. Existing destination-specific persistent keys and opaque transaction ID remain unchanged. Acknowledgment means queued/dispatched locally, not verified Google reception. Previously acknowledged events are not automatically replayed. Stable transaction IDs help destination deduplication if a dispatch is retried across page reloads.
- Existing paid-invoice or explicitly enabled cash-on-delivery eligibility remains intact. A success page is not proof of payment. Ads still requires enabled standard purchase, valid configured ID/label, US mode, and verified trusted-edge US country. GA4 does not require the US region in worldwide mode. No consent overrides, personal identifiers or real product IDs are added. Review applicable privacy and Google policies before enabling external measurement.

## First: diagnose the existing test order, no new purchase needed

After installing, run from the project root (inside the PHP container):

```
php docs/analytics-pro-v1.7.3-diagnose.php YOUR_TEST_ORDER_NUMBER
```

This read-only application command prints eligibility, currency, quantity, subtotal, discount, shipping, tax, invoice totals, previous local acknowledgments and relevant settings. It does not print customer data or credentials and performs no intended writes. If `no-invoice` or `invoice-not-paid`, confirm actual payment in the gateway; correct legitimate payment/invoice reconciliation rather than fabricating a purchase. If an eligible order is already acknowledged, check Google ingestion before deciding whether a controlled recovery is necessary. Do not delete deduplication keys blindly.

## Install

1. Back up the eight changed application files or commit the current project. Compare `git hash-object PATH` to `docs/analytics-pro-v1.7.3-baseline-git-blobs.txt` before replacing. New docs are safe to add.
2. Extract into the project root.
3. Run `php artisan optimize:clear`, `php artisan route:list --path=analytics-pro`, `php artisan responsecache:clear` (if available) and `php artisan queue:restart`. Restart long-lived Octane/PHP workers if used. Purge CDN/HTML cache; checkout and success responses must never be CDN-cached. Verify success has Cache-Control no-store.
4. Confirm `google-tag.js?v=1.7.3` in Network. Check Google Tag Manager/direct Google settings, GA4 ID, and journey switch. Do not broaden Ads region scope or spoof the trusted header. If testing outside verified US region, absence of Ads conversion is expected with current settings.

## Verify

Use a legitimately paid order or a real explicitly enabled COD order. On success open Console:

```
window.AnalyticsProGoogleTag?.status()
```

Expected `version: '1.7.3'`, `initialPurchaseReason: 'eligible-pending'` for an eligible unacknowledged order, `purchaseDispatchCount: 1` for GA4 alone or `2` when Ads also qualifies, and `purchasePollStatus: 'ok'`. Subsequent `purchaseReason: 'already-dispatched'` is expected after acknowledgement. Inspect Network POST `analytics-pro/google-tag/purchase` response, but do not share the context token, CSRF token or other identifiers. If `purchaseHttpStatus` is 419/503/422, inspect the endpoint and server logs. Compare GA4 value to merchandise total (grand total minus tax and shipping); Ads value to grand total. Verify the actual outbound purchase hit and GA4 report, not merely queued events. The 18.30 observed in the capture is a cart value only. A test order with tax could have a different grand total.

Google Enhanced Measurement is still active in the capture. Disable automatic history-change page views and form interactions in the web stream (or all Enhanced Measurement if not needed); check automatic event detection on the Google tag. Code cannot change remote Google settings. Denied storage can limit cross-page session stitching.

## Testing and rollback

`php docs/analytics-pro-v1.7.3-smoke.php` and `node docs/analytics-pro-v1.7.3-browser-smoke.cjs` are offline fixtures. They simulate a behavioral-cache failure, direct controller snapshot, independent endpoint, legitimate paid/unpaid and tampered-context cases, and local dispatch. They are not production payment/Google integration tests. The local environment does not have a bootable copy of the full app or its database. No external refunds, background purchase delivery without a browser success/context, or changes to actual gateway behavior are introduced. Restore the eight original files and clear caches to roll back; no database rollback needed.
