# Analytics Pro v1.7.2 — targeted purchase recovery and audit

Baseline: `a98ac2863f63fe72684d64a0e01571f25d6d45be` (`made some changes for ga4 purchase event`). Five application files changed; no core checkout rewrite or schema change. First-party reports, product data and existing Google switches remain unchanged.

## Capture comparison (actual hitInfo records)

| Metric | v1.7.0 | v1.7.1 |
|---|---:|---:|
| Tagged page loads | 5 | 5 |
| Tag Assistant messages | 92 | 95 |
| Outbound GA4 hits | 27 | 21 |
| page_view | 11 | 6 |
| user_engagement | 4 | 3 |
| view_item_list | 3 | 3 |
| select_item, view_item, search, add_to_cart, begin_checkout, add_shipping_info, add_payment_info | 1 each | 1 each |
| form_start, scroll | 1 each | 1 each |
| purchase / Google Ads conversion | 0 / 0 | 0 / 0 |

The latest capture's add_to_cart (#66), begin_checkout (#67), add_shipping_info (#92) and add_payment_info (#93) hits each contain USD 18.30, one generic item, price 18.30. The latter two were delivered after reaching success, consistent with the previous 8-second poll. The values are internally consistent but actual order/invoice totals are absent. Product selection/view prices are omitted rather than invented. Generic item IDs deliberately prevent disclosure of individual catalog items; GA4 item-level product reporting is not supported by this adapter. Three list events report 12 generic item impressions each, not 12 purchased units. Google Ads diagnostic still CONVERSION_PENDING. Five distinct page-level client IDs were observed, with denied storage; this is not a reliably stitched single-user GA4 funnel.

## What changed and what is not proven

- Add an authenticated, encrypted, one-hour success-context fallback, issued only for the order already authorized by the existing success route. It is bound to the current session and channel, recovered in same-origin POST requests, removed from the DOM before the Google tag loads, and never queued in the Google data layer. A valid current success token takes precedence over old cached context. A token from another session, tampered or expired token cannot authorize an order. Existing session/cache context remains supported. Do not cache success HTML at the CDN/FPC; the existing success page contains order-specific data. No raw order ID is accepted from a client.
- Distinguish missing invoice, nonpaid invoice, insufficient invoiced amount, zero/invalid total and cancelled/closed/fraud status. Compare amounts at the existing database's four-decimal precision; no tolerance for real underpayment. Null invoice state is not paid. Existing explicit offline COD setting remains required for COD-on-placement. A success URL alone never proves payment.
- Checkout and success poll at two seconds while waiting; acknowledgment follow-up remains 250 ms, other pages and errors use eight seconds. This reduces latency but cannot guarantee delivery before navigation. No changes to checkout selection/order submission code.
- Add `successContextPresent`, `lastHttpStatus` and granular `purchaseReason` to existing local status API. No order ID, token, or customer details in that API.
- The missing purchase's actual cause is not proven by Tag Assistant. It could be an unpaid order, missing context, a prior local dispatch acknowledgment, configuration or an API failure. This patch improves recovery and makes the distinction observable; it does not force a purchase or Ads conversion for an ineligible order. Stable transaction dedup keys are unchanged; do not delete them. Existing local acknowledgment indicates dispatch, not confirmed Google ingestion. No external refunds or guaranteed background delivery for orders without a success-page visit.

## Installation

Back up/commit the current app. From the project root, verify every baseline hash before overlay. Run in the actual PHP container:

```sh
PATCH=/tmp/erosallure-ap172
mkdir -p "$PATCH"
unzip /path/to/erosallure-analytics-pro-v1.7.2.zip -d "$PATCH"
while read -r expected path; do
    actual=$(git hash-object "$path") || exit 1
    [ "$actual" = "$expected" ] || { echo "BASELINE MISMATCH: $path" >&2; exit 1; }
done < "$PATCH/docs/analytics-pro-v1.7.2-baseline-git-blobs.txt"
cp -a "$PATCH/." ./
php artisan optimize:clear
php artisan route:list --path=analytics-pro
php artisan responsecache:clear
php artisan queue:restart
```

If responsecache:clear is unavailable use the project's normal FPC purge. Purge CDN HTML/cache and hard refresh. Confirm `google-tag.js?v=1.7.2` loads. No migrations/npm/composer install. For rollback restore only the five application files from the verified baseline or your backup; clear caches. Do not reset transaction keys.

## Required Google configuration

Latest capture still has automatic history-change page_view (#31) and automatic form_start (#70), scroll (#75). Turn off Enhanced measurement in GA4 Admin > Data streams > web stream, including browser-history changes and form interactions; check Google tag automatic event detection too. Do not add a second tag or override actual consent. The capture's `send_page_view=false` now suppresses the initialization duplicate, and application page views are already one per document. Review permissions and configuration before enabling external commerce measurement, especially for a sensitive catalog. Do not send individual product IDs, form input values or customer information to Google. Do not enable enhanced conversions or personalized advertising. With denied storage, GA4 session attribution and reporting are limited; no workaround to force persistent identifiers.

## Mandatory retest and order audit

Use a legitimate eligible order in a test environment. On success, wait for a poll (normally within two seconds once the tag loads), then run:

```js
window.AnalyticsProGoogleTag?.status()
```

Copy only the status object (no CSRF, token, raw payment payload, or customer details). Confirm `loaded`, `journeyEnabled`, `pollStatus`, `successContextPresent`, `lastHttpStatus`, `purchaseReason`, `adsReason`. Before success, missing context is normal. At success:

- `eligible-pending` -> dispatch queued, then `already-dispatched` after acknowledgment; validate the actual outbound hits separately.
- `no-authorized-order-context` -> context recovery unavailable; inspect success template/cache/session.
- `no-invoice`, `invoice-not-paid`, `invoice-total-below-order-total`, `cod-not-enabled`, `zero-order-total`, `invalid-order-total`, `order-cancelled-closed-or-fraud` -> payment/business-state issue; compare actual order, do not force conversion.
- `server-inspection-failed` / `lastHttpStatus=503` -> inspect Laravel logs and DB/cache health; 419 means session/CSRF expiry; 429 is throttle; no token or PII in logs.
- `adsReason` only ready with valid Ads ID/label, standard purchase enabled, existing US-only Ads mode and trusted server-side US country detection. Worldwide GA4 does not override Ads eligibility. Do not spoof a region or create fake production conversions.

Run included `analytics-pro-v1.7.2-order-audit.sql` in Adminer against your test order number to compare actual values. GA4 purchase value = grand_total - shipping_amount - tax_amount; Ads value = grand_total. `quantity`, currency, tax and shipping should match the order. The sample capture's 18.30 is not assumed to be the final charged total. Refresh success and verify no duplicate dispatch. Test paid, pending, cancelled, partial payment, enabled/disabled COD, multiple items/quantity, discounts, tax/shipping, guest/customer, buy-now and regular cart. Check cart, removal and wishlist events separately as they were not performed/observed in this capture. Export new Tag Assistant JSON and compare to admin order audit and local status.

## Tests and limitations

Run `php docs/analytics-pro-v1.7.2-smoke.php` and `node docs/analytics-pro-v1.7.2-browser-smoke.cjs` in the patched project. These are offline contract tests, with stubs for Laravel/DB/cache/Google; encryption stub only simulates token authenticity. The full application, live MySQL, payment processor, remote Google settings and ingestion have not been tested here. No production deployment or GitHub push performed.
