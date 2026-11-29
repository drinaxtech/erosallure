# Analytics Pro v1.3.0 — automatic first-party aggregate events

**Base:** `drinaxtech/erosallure` main commit `d7c8baa3b667abc7498219c5864202a402df4d39` (v1.2.0). All 12 modified application files were compared by Git blob hash against this commit. No files from Bagisto core are replaced. Existing first-party events, historical data, Google read-only reports, credentials, provider configuration and existing opt-in mode remain available. No live external tag transmission is introduced.

## Installation

1. Back up the application and database; deploy to staging first. This is an incremental upgrade for an installed v1.2.0, not a fresh install. Ensure both original and v1.2.0 migrations are applied. Verify the baseline hashes in the manifest before overwriting if the project has newer local edits.
2. Extract this ZIP into the Laravel project root. Do not delete any other files. If using a container, run the following inside the actual application container, not the MySQL container.

```bash
php artisan optimize:clear
php artisan migrate --path=database/migrations/2026_11_29_230000_create_analytics_pro_daily_counts_table.php --force
php artisan migrate --path=database/migrations/2026_11_29_233000_create_analytics_pro_daily_products_table.php --force
php artisan optimize:clear
php artisan route:list --name=analytics_pro
```

The first migration is from v1.2.0 and is not duplicated in this patch; if already applied, Laravel skips it. If not present, install the v1.2.0 upgrade first. Clear existing full-page cache (`php artisan responsecache:clear` if available in this deployment) and any proxy/CDN cache for HTML. Hard-refresh storefront pages so they use `analytics.js?v=1.3.0`. No npm build or extra dependency is needed. Restart long-running app/queue workers using the deployment's normal workflow so they see the new code. Keep the existing analytics-pro queue for order/refund tracking; automatic aggregates are written directly.

## Configuration

Configure > Analytics Pro > General, select the actual storefront sales channel:

- Enable Analytics Pro: ON (existing master kill switch; explicit OFF is respected).
- Automatic anonymous page views: ON (existing setting).
- Automatic anonymous e-commerce events: ON (new, defaults to ON when no saved setting exists).
- Enable consented behavioral analytics: OFF (legacy detailed mode; automatic mode takes precedence even if the old switch is ON).
- Count cash on delivery orders as purchases on placement: keep your current preference.
- Retention: 30 days or existing 7–90 day setting.

Save. The Analytics Pro-specific Allow/Reject controls are not displayed in automatic mode. Existing Bagisto GDPR controls for other optional technologies are not changed. No visitor consent receipt is created or read by automatic counting. The existing shop session and CSRF protection are still used by browser event requests; no new visitor tracking cookies, event UUIDs or session identifiers are written into the aggregate analytics tables. Validate the legal basis, privacy notice, infrastructure logs and any local consent requirements before activating even first-party measurement; aggregation alone is not a blanket exemption from privacy law.

## Event collection semantics

| Event | Automatic source / definition |
|---|---|
| page_view | Successful storefront GET HTML responses, excluding APIs/admin/errors/prefetch; existing v1.2.0 mechanism |
| view_item | Browser marker on product view |
| view_item_list | Browser marker batches of newly rendered product IDs (max 100 per event); list impressions not unique visitors |
| select_item | Existing browser click listener |
| add_to_cart | Successful persisted quantity increase; Buy Now counts basket addition only |
| remove_from_cart | Successful persisted quantity decrease/removal |
| view_cart | Full cart page or mini-cart visible; existing JS |
| begin_checkout | Successful checkout page HTML response; reload counts again; summary AJAX does not count in automatic mode; no cart-session analytics marker |
| add_shipping_info | Accepted existing shipping API response |
| add_payment_info | Accepted existing payment API response |
| search | Search page loaded; no query text stored |
| add_to_wishlist | Existing successful wishlist creation and verified cart-to-existing-wishlist update hook |
| purchase, refund, order_placed | Existing server transactional path, payment eligibility, transaction deduplication and queue unchanged |

Automatic behavioral events are stored in `analytics_pro_daily_counts` (day + channel + event + total) and when applicable `analytics_pro_daily_products` (day + channel + event + product ID + occurrence count + quantity). Product IDs are catalog dimensions, not visitor IDs; no event-level payloads or precise timestamps are written by the automatic collector. Checkout-page count has no product breakdown. Event and product updates occur in one transaction, deferred until outer commit where relevant; typical list batches use grouped SQL increments. No external requests. Historical detailed opt-in records are not converted or deleted by this upgrade; existing retention still applies. Transactional analytics retain their existing order/refund references. The admin report combines historical detailed data and daily aggregates; counts are not sessions or unique visitors and cannot support person-level attribution or funnel sequencing. No deduplication ID is retained for automatic browser events, so repeated requests can increment; the frontend does not retry POSTs and existing list/Buy Now suppression remains. Bots can inflate counts; pages served entirely outside Laravel may be excluded; JS events require JavaScript, the existing shop session and CSRF. Aggregate product counts can be sparse; limit access and retention appropriately.

## Verify

Visit `/analytics-pro/state` on your storefront. Expected fields in automatic mode (do not share the CSRF value):

```json
{"enabled":true,"allowed":true,"anonymousBehavior":true,"moduleEnabled":true,"pageViewEnabled":true,"externalAllowed":false}
```

`allowed` now means eligible to collect, not a stored consent receipt when anonymousBehavior is true. In DevTools Network inspect same-origin `/analytics-pro/events` calls after browsing a product, category, search or cart. Expect 204; no `event_id` in automatic-mode payloads. If API says disabled, check correct channel and `tbl_core_config` (keys `analytics_pro.general.settings.enabled`, `anonymous_behavior`, `anonymous_page_views`). If state is correct but no JS events, clear FPC and check that `/analytics-pro/analytics.js?v=1.3.0` is loaded and that existing marker attributes appear. No GTM/GA4 external requests are expected.

Adminer read-only checks (configured `tbl_` prefix):

```sql
SELECT channel_code, day, event_name, total
FROM tbl_analytics_pro_daily_counts
ORDER BY day DESC, channel_code, event_name;

SELECT channel_code, day, event_name, product_id, occurrences, quantity
FROM tbl_analytics_pro_daily_products
ORDER BY day DESC, event_name, product_id
LIMIT 100;
```

Open Admin > Marketing > Analytics Pro, select the correct channel and date range. The old raw events table may remain empty until an order/refund (or legacy opt-in event); automatic counts are in the aggregate tables. No backfill or fabricated events.

## Maintenance and rollback

Keep the existing scheduled `php artisan analytics-pro:maintain` command; it now prunes both aggregate tables using channel retention. It must be scheduled separately if not already scheduled. Master switch OFF stops collection; to return to old opt-in behavior, turn automatic e-commerce events OFF and legacy consented behavioral analytics ON; page counter has its own switch. To revert the code, restore the baseline application files, remove the new service class after restoring references, clear caches and restart workers. Keep the new table and existing daily totals for potential reinstatement; v1.2.0 will not show the new behavioral counts. Do not run destructive migration rollback unless the aggregate table is backed up and deliberately being removed. No existing product/order/config records are modified by the migration.

## Validation

PHP 8.4 lint and Node syntax check; 33 offline PHP assertions using framework/DB doubles, four Node VM frontend checks. Run from project root:

```bash
php docs/analytics-pro-v1.3.0-smoke.php
node docs/analytics-pro-v1.3.0-browser-smoke.cjs
```

Not a live Laravel/MySQL integration or real-browser test. Before production, test guest/account checkout, Buy Now, quantities and removals, wishlist add/move, payment methods, shipping validation, failed operations, full/partial refunds, channel filters, dashboard totals, old opt-in mode, FPC cache and module disabled mode. Check actual traffic latency and SQL query performance. Zero functionality loss cannot be guaranteed without those regression checks.
