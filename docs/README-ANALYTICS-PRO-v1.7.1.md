# Analytics Pro 1.7.1 — Tag Assistant follow-up

Baseline: `drinaxtech/erosallure` main `cd532efe6d354eeb05b8ec3f0526867c9af13ceb`. The seven replaced files match the GitHub compare blob hashes. Upgrade from deployed 1.7.0; not a standalone replacement for 1.6.0. No push/deployment was performed.

## Audit: tag_assistant_erosallure_com_2026_11_30.json

92 messages, 5 distinct page-load groups, 27 outbound GA4 hits, 11 page_view (5 initialization, 5 explicit, 1 history change), 4 user_engagement, 3 view_item_list, 1 each select_item, view_item, search, add_to_cart, begin_checkout, add_shipping_info, add_payment_info, form_start, scroll. No GA4 purchase or Ads conversion. Google Ads flow state CONVERSION_PENDING. GA4 ID G-55H4LZVFKK and Ads action AW-18598333281/GKHHCLvswcAdEOGWsKRF match intended configuration. Only GA4 destination detected. The export does not prove whether a paid invoice exists, whether Ads was enabled or US region verified, or actual cart/order prices. Unobserved remove_from_cart, view_cart, wishlist and refund events cannot be classified as failures without testing those actions. No raw customer data or captured debug identifiers are included in this patch.

Confirmed: each of 5 page groups sent two page views; search sort generated an extra automatic view with an unmasked URL. Enhanced measurement sent checkout form destination and field metadata, plus scroll. Manual GA4 events used `store_item` with quantity 1 and no value/currency. No `search_term` is sent intentionally. `store_item` is not a real SKU; per-product reporting remains internal. GA4 cannot reconstruct a full cookie-based user funnel with denied storage.

## Changes

- Recorder bridges verified item quantities, currency and value into the short-lived Google buffer; buffer contains no individual SKU, product title, search text, payment or shipping method, customer or address data. Quantity is a sum, and the generic item's price is a weighted average to match the aggregate. View/list/select/wishlist events only have quantities when provided by the existing authoritative recorder; no invented product prices or missing currencies. Cart mutations, view_cart and checkout events with known cart totals include value/currency. Empty/legacy-buffer entries without actual quantities do not fabricate one. `begin_checkout` reads the existing cart snapshot. Existing detailed internal event data remains unchanged.
- Purchase now remembers the server-authorized order in the session for 1 hour, in addition to the cache; the successful checkout HTML route independently captures authorized order context after the controller and view complete. No client order IDs accepted. This addresses a possible lost-context failure, not a proven cause of the captured missing purchase. Existing paid-invoice/COD eligibility and separate durable dedup keys remain. GA4 value = order grand total minus shipping and tax; tax and shipping passed separately; Google Ads value = grand total. OrderRepository::collectTotals confirms subtotal + shipping + tax - discounts. Aggregate quantity = sum of parent order-item qty_ordered. No real product identifiers. Purchase sends only when eligibility, amount and quantity are valid. No guaranteed exactly-once external delivery: acknowledgments record local dispatch, not Google receipt. Already acknowledged conversions are not replayed.
- Console reports `pollStatus`, `purchaseReason`, `adsReason` (no customer/order identifiers). Retains opt-outs and consent defaults. Ads requires existing verified US region and explicit permission; no spoofing or forced consent. No new consent UI. Browser adapter sets global `send_page_view=false` before direct tag config, retaining a single manual page view per loaded document. A second remote automatic hit cannot be reliably prevented by local code alone; configure Google-side settings below and verify. Google-owned code may still access page metadata. Code is not a guarantee of anonymity or regulatory compliance.
- No schema changes. No modifications to payment gateway, checkout UI, shipping methods, first-party database records, other provider integrations or existing reports. External refunds and purchases without a success visit remain unsupported. No backfill of the test order. Search keyword, exact individual prices/SKUs, and payment/shipping labels are not externally exported; item-level GA4 reporting is intentionally not supported for this sensitive catalog. Per-product and detailed reports are first-party.

## Installation on staging

Back up app files and database. Extract this ZIP to a temporary folder, then from your application root check the seven original files before copying:

```sh
PATCH=/tmp/erosallure-ap171
mkdir -p "$PATCH"
unzip /path/to/erosallure-analytics-pro-v1.7.1.zip -d "$PATCH"
while read -r expected path; do
  actual=$(git hash-object "$path") || exit 1
  [ "$actual" = "$expected" ] || { echo "BASELINE MISMATCH: $path" >&2; exit 1; }
done < "$PATCH/docs/analytics-pro-v1.7.1-baseline-git-blobs.txt"
cp -a "$PATCH/." ./
php artisan optimize:clear
php artisan route:list --path=analytics-pro
php artisan responsecache:clear
php artisan queue:restart
```

If responsecache:clear isn't available, use your normal Bagisto/FPC purge. Purge CDN HTML and hard refresh. Run in your actual PHP container. No new migration/npm/composer install. Preserve current GA4 ID, Ads ID/label and integration credentials. To roll back, restore the seven listed files from `cd532efe` or your backup and clear caches. Do not delete analytics transaction keys.

## REQUIRED Google-side changes

GA4 Admin > Data streams > Web stream > Enhanced measurement: turn it off, or at least disable browser-history page changes, form interactions, site search, scrolls, outbound clicks and other unreviewed automatic measurements. Review Google tag > Manage automatic event detection and any linked destination. Keep the tag's `send_page_view=false` and manual page_view only. If a Google-managed initial page_view still fires (as in the export), investigate remote initialization/default settings and any duplicate installation; do not add another script. Google documents that history-based views may still fire despite send_page_view=false. Do not turn on enhanced conversions, remarketing, user-provided data or personalized advertising. Confirm chosen measurement is permitted before use.

Google documentation:
- https://developers.google.com/analytics/devguides/collection/ga4/views
- https://support.google.com/analytics/answer/9216061
- https://developers.google.com/analytics/devguides/collection/ga4/ecommerce

## Re-test

1. Open Console `window.AnalyticsProGoogleTag?.status()`; loaded=true, journeyEnabled=true, pollStatus=ok. Before purchase, purchaseReason=no-authorized-order-context is normal. On successful eligible payment expect eligible-pending then already-dispatched (after local acknowledgment). `order-not-eligible-paid-invoice-or-enabled-cod-required` means the server did not consider this a paid order; check order status/invoice, don't mark a failed payment as purchase. `invalid-order-breakdown` indicates mismatch in order amounts/quantity. `request-failed` means inspect same-origin POST /analytics-pro/google-tag/journey response and application log. Never share CSRF or raw checkout payloads.
2. `adsReason=ready` only when Ads toggle, valid ID/label, US sitewide toggle, verified trusted US region and journey delivery are all active. `us-region-unverified` is not an application payment error. Test only using an authorized real US-region test if applicable, not a fabricated country header. Do not create fake production conversions. The trusted-country header must originate from a locked-down trusted edge.
3. Use a legitimate test environment/order; compare invoice/order grand total, currency, shipping, tax, total_qty_ordered against the Google event. Example only: 2 units totaling $55.99 net merchandise, tax $4.00, shipping $0, charged total $59.99. GA4 value 55.99; tax 4; shipping 0; generic quantity 2; weighted price 27.995; Ads value 59.99. Test with nonzero shipping, discounts, multiple quantities and alternate currencies. Refresh and confirm no second purchase for the same transaction. Local state already-dispatched is not proof Google accepted it.
4. Retest all unobserved events (cart page/drawer, remove, wishlist), failed checkout, successful automatic/manual shipping and payment, plus opt-out. Verify one page_view per document after remote settings correction, no history URL or form hits. Compare new Tag Assistant hits and network receipt, then GA4 reports/Ads diagnostics. Google DebugView may be limited with denied storage.

## Validation limitations

PHP 8.4 lint, Node syntax, updated offline PHP fixtures and simulated browser scenarios passed after overlaying the patch on 1.7.0. The full Bagisto application, MySQL, real payment gateway, Google settings and live ingestion were not available for integration testing. The capture itself cannot verify the actual charged amount or reason for absent purchase. The new diagnostic identifies the next concrete blocker without falsely counting unpaid orders. Staging verification is required before production.
