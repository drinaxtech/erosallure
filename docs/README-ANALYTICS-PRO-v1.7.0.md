# ErosAllure Analytics Pro 1.7.0 — checkout and purchase journey

**Baseline:** `drinaxtech/erosallure`, `main`, commit `9bf03782dbfac984a964a499e28550292b08c710` (fixed analytics pro, 2026-11-30). Inspected via GitHub connector. No changes pushed to GitHub or deployed. Package includes only changed and new files; no dependencies or database dumps. This is a locally syntax-checked and fixture-tested release candidate, not a live-certified deployment.

## What changed

- The old Google adapter queued `page_view` only; the referenced GooglePurchase class was absent. Introduces the missing class, a short-lived same-origin delivery buffer, and an explicit admin switch for external journey delivery. Preserves GTM and legacy reviewed-page opt-in modes. New direct Google mode uses the configured GA4 ID instead of GTM, never both. Existing first-party anonymous aggregate counts and product reports remain in place.
- `CheckoutObservation` now recognizes the real custom `shop.erosallure.checkout.proceed` and `shop.erosallure.checkout.shipping` routes, including automatic `free_free` shipping and sole-payment selection, plus standard manual routes. Successful checkout page loads bridge begin_checkout to Google without incrementing the original first-party counter again. Redirect/error responses are not treated as completed steps.
- Existing server-originated successful cart/wishlist events and validated browser observations enter the Google delivery buffer, only if explicitly enabled. Browser receives event names and delivery UUIDs, not product IDs or titles. Buffer uses a shared Laravel cache, session-derived HMAC key, atomic lock, max 100 records and 15-minute expiry. Browser sends acknowledgments after local dispatch and retries failed endpoint calls. Acknowledgments are local, not confirmations by Google; cross-tab concurrency, browser close, blocked tags, expiry, cache loss and intermittent network may still lead to loss/duplicates. Purchases use stable HMAC transaction IDs and durable per-destination acknowledgment keys in the existing analytics_pro_transaction_keys table; Google deduplication additionally relies on Google receiving the same transaction ID. Never claim exactly-once external delivery.
- Purchase context derives solely from the already authorized success-page order and matching session/channel; no browser-provided order ID accepted. Requires a fully invoiced paid order (or explicitly enabled COD), excludes canceled/closed/fraud, and rechecks status before delivery. Amount and currency derive from the order; opaque HMAC ID is stable per channel and order increment ID. Separate GA4 and Ads delivery markers. Ads keeps existing US-only gate and explicit standard purchase toggle. No raw order reference, customer email, addresses, item/SKU, search terms, payment method or shipping method exported by adapter. The generic `store_item` represents an aggregate event, not a real SKU or item count. Order success also reconciles the internal purchase synchronously, keeping queued sales/refund listeners intact. Removed only the old hard-coded conversion script from the custom success page; rest of that template was compared against source after removal.
- First-party refund/order events still handled by existing worker/reconciliation. External refunds, delayed purchases occurring after the 15-minute browser-context window or without a success-page visit, individual GA4 product reporting, social pixel/CAPI delivery, and full user-level GA4 funnel stitching are **not** delivered by this patch. Do not send sensitive catalog attributes or personal data to third parties. No new cookie consent popup is introduced in automatic mode. Denied storage and opt-out signals are maintained. A third-party script may still receive device/network information or access page context; this is not equivalent to anonymous or consent-exempt measurement. Enable only where permitted by Google policies and applicable privacy rules. Review enhanced measurement, tag settings, and existing consent platform before enabling. No remarketing, enhanced conversions, user-provided data or personalized advertising is implemented.

## Installation (staging first)

1. Back up the application, database and current configuration, or commit your existing files. Confirm the files match the inspected baseline. If they differ, review a diff before replacing. From the project root, after extracting the archive to a temporary directory (not yet overwriting source), run:

```bash
PATCH=/tmp/erosallure-ap17
mkdir -p "$PATCH"
unzip /path/to/erosallure-analytics-pro-v1.7.0.zip -d "$PATCH"
while read -r expected path; do
    actual=$(git hash-object "$path") || exit 1
    if [ "$actual" != "$expected" ]; then
        printf 'BASELINE MISMATCH: %s\n' "$path" >&2
        exit 1
    fi
done < "$PATCH/docs/analytics-pro-v1.7.0-baseline-git-blobs.txt"
```

2. From your project root, once verified, copy the patch files (only the archive's changed/new files):

```bash
cp -a "$PATCH/." ./
php artisan optimize:clear
php artisan migrate:status
php artisan route:list --path=analytics-pro
php artisan responsecache:clear
php artisan queue:restart
```

Run artisan commands in your actual PHP application container if using Docker. If responsecache:clear is unavailable use your established Bagisto/FPC purge method. Purge CDN HTML cache if enabled. No new migration, Composer install or NPM build is needed. The existing three Analytics Pro migrations must have already run, including the transaction keys table. If migration status shows pending, review and run normal `php artisan migrate --force` only after backup and approval. Use a shared, lock-capable cache (Redis, database or a suitable file cache on single instance). Check cache and cache_locks tables if using the database driver. Confirm the analytics-pro queue is consumed by a supervised worker, not a one-off terminal process. Existing maintenance command: `php artisan analytics-pro:maintain --reconcile-hours=24` (review the reconciliation window first; internal sales/refunds only; no external backfill).

3. Run the shipped offline tests, if PHP/Node are installed:

```bash
php docs/analytics-pro-v1.7.0-smoke.php
node docs/analytics-pro-v1.7.0-browser-smoke.cjs
node --check public/analytics-pro/google-tag.js
```

## Admin setup

`Admin > Configure > Analytics Pro > General > Settings`: Enable Analytics Pro ON, automatic anonymous page views ON and anonymous e-commerce events ON. Legacy consented behavioral mode need not be enabled when automatic mode is ON. Offline purchases only if you intend COD orders to count at placement.

`Admin > Configure > Analytics Pro > Integrations > Google Analytics 4`: Measurement ID `G-55H4LZVFKK`; preserve your existing property ID and reporting credentials.

`Admin > Configure > Analytics Pro > Integrations > Google Tag Manager`: after privacy/policy review, Enable Google measurement ON, Worldwide sitewide measurement ON (if appropriate), Direct Google tag (instead of GTM) ON, Enable Google journey and purchase delivery ON. New direct/journey switches default OFF for safe upgrades. GTM container `GTM-KN6T2RBW` stays saved; direct mode will not load it. If you choose GTM instead, leave Direct Google OFF and configure one published container for the events below. No additional Google snippet anywhere else. Disable enhanced measurement and automatic page_view, Google signals, advertising personalization, enhanced conversions, user-provided data, automatic form tracking, URL passthrough and any collection of product or customer data. For GTM, review all tags, triggers and variables before publishing; arbitrary tags can inspect page data.

`Admin > Configure > Analytics Pro > Integrations > Google Ads`: Conversion ID `AW-18598333281`, Purchase conversion label `GKHHCLvswcAdEOGWsKRF`. Enable standard Ads purchase conversion only after confirming eligible measurement and US regional gate. US sitewide setting must also be ON. If a trusted edge provides an authenticated country header and strips spoofed client headers, set in `.env` (example only for a properly locked-down Cloudflare origin):

```dotenv
ANALYTICS_PRO_GOOGLE_TRUSTED_COUNTRY_HEADER=CF-IPCountry
```

Do not trust arbitrary incoming headers. The default empty setting fails closed for US-only delivery. Worldwide GA4 can operate without a trusted country header; Ads will not. Clear configuration cache after changing env. The previous repository referenced this config key without a corresponding config file; the patch adds it. Do not enable Ads for other regions by spoofing the header. Google Ads/GA4 tags and enhanced-measurement settings must be checked in the Google accounts; this package does not alter them.

### GTM mode (optional)

Set Google Tag ID to configured GA4 ID, disable automatic page_view and use one custom-event trigger per event (or a reviewed regex). `page_view` plus `view_item`, `view_item_list`, `select_item`, `add_to_cart`, `remove_from_cart`, `view_cart`, `begin_checkout`, `add_shipping_info`, `add_payment_info`, `search`, `add_to_wishlist`, `purchase`. Read `ecommerce` from the data layer; do not add sensitive fields from the page, and use generic metadata. Ads tag trigger only `analytics_pro_ads_purchase` with the top-level `transaction_id`, `value` and `currency`; use configured ID/label. Publish only after reviewing consent behavior. In direct mode this extra GTM work is unnecessary.

## Staging verification

- Open storefront with browser Developer Tools. Confirm `/analytics-pro/google-tag/state?page=home` returns `configured`, `enabled`, `eligible`, `mayLoad` true, `directGoogle` true in direct mode, `journeyEnabled` true, `measurementId` equal to the configured ID. `container:null` is expected in direct mode; `regionUS:false` is acceptable for worldwide GA4. Do not share the CSRF value. `commerceDelivery` indicates Ads eligibility, not receipt.
- Console: `window.AnalyticsProGoogleTag?.status()` (loaded and queuedEvents indicate local queueing only). Network: one Google loader (gtag/js OR gtm.js), same-origin journey POSTs 200, and applicable Google collect/conversion requests. Do not use raw event payloads containing personal details. Check Google Tag Assistant and GA4 Realtime/DebugView (debug mode if authorized); verify Google receives the events, not just the local JS object. Denied-storage mode can limit or delay reporting and funnel attribution; ad blockers also affect it.
- Browse category, product, search, add/remove/quantity-change cart, cart drawer, cart page, wishlist; then start checkout, test automatically selected free shipping/sole payment, and manual selection (if available). Confirm the first-party dashboard increments expected counts and the Google event names are delivered where eligible. Test guest/customer and buy now flow.
- Place a legitimate paid sandbox/test order (avoid creating fake production conversions). Confirm order_placed and purchase are distinct; paid invoice triggers internal purchase once, success view reconciles without duplicating. Confirm one external purchase per stable HMAC order ID, one conversion only if authorized US Ads, correct USD amount, and no order/customer/item identifiers exposed by adapter. Verify retries, refreshing, and multiple tabs; Google must deduplicate the same transaction ID. Test unpaid/failed/cancelled order and opt-out; no purchase/Ads event should be emitted. COD only if configured. Verify success page still renders addresses, totals, order reference, and navigation.
- Confirm normal storefront and admin reports unaffected, and queue/refund/maintenance behavior continues. Verify full-page cache does not cache personalized checkout responses. Use browser network inspection to check that Google itself does not collect any disallowed information before enabling production measurement. If status is conflicting-tag, identify duplicate loader before removal; do not disable conflict protection blindly.

## Rollback

Turn Google journey delivery OFF to stop new external buffering/dispatch; turn direct Google OFF to return to GTM, or master Google measurement OFF to stop external measurement. To fully revert, restore the ten changed existing files from your backup (manifest), delete the three new application/config files (GoogleJourney.php, GooglePurchase.php, config/analytics_pro_google.php), and clear app/FPC/CDN caches. Remove these new docs if desired. Do not roll back the existing analytics migrations; no new schema was introduced. The old hard-coded conversion snippet was removed intentionally and may return on full source rollback; review it first to avoid sending duplicate or unverified conversions. Existing durable transaction keys are intentionally not deleted.

## Validation and limitations

PHP 8.4 lint and Node JavaScript syntax checks passed locally. 30 offline PHP fixture assertions and six simulated browser scenarios passed. The modified success page matched the inspected source with exactly the previous conversion block removed (length and FNV-1a checksum). ZIP integrity tested. GitHub source was read through connector; direct clone/network access in the local environment was unavailable, so a full Laravel/Bagisto boot, database-backed integration test, actual payment gateway test, live browser, live Google transmission and regression suite were not executed. Do not consider this a proof of zero functionality loss; stage and verify before going live. No repository mutation performed.
