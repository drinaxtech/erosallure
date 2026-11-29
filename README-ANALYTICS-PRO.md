# ErosAllure AnalyticsPro v1.0.0 — staging candidate

Baseline: `drinaxtech/erosallure` main commit `67378b4aacc7c01363201c241eb564bc372b500c` (27 November 2026). Laravel 13 / PHP 8.4. All module files are new except `bootstrap/providers.php`, which has exactly one added provider registration. The original Git blob hash is `e439ce8d138588265f0382d7d5c15b166a7fdfd5`. The module uses the existing `App\\` PSR-4 namespace, so Composer, dependencies, Bagisto packages, existing checkout controllers, payment integration, and theme overrides are untouched. No migrations to existing order/product/customer tables; only new tables, respecting Laravel's database prefix.

## Scope and deployment status

This archive implements a first-party analytics foundation: channel-scoped native Bagisto configuration for GTM, GA4, Google Ads, Meta, TikTok, Snap, Pinterest, Reddit and X; encrypted credential storage; a reporting dashboard; consent-gated behavioral capture; backend transactional recording; event-level and transaction-level deduplication; product-performance reports; event mapping reference and synthetic payload examples. All thirteen requested event names have capture paths. `order_placed` is an additional separate business event.

**This is not a complete live seven-pixel/CAPI implementation.** ErosAllure includes intimate/adult products; transmitting browsing, search, wishlist, cart and purchase behavior or identifiers to advertising platforms may violate sensitive-data restrictions. External transmissions are intentionally hard-locked in this release. No GTM container, Google tag, Meta Pixel, CAPI, TikTok advanced matching, Snap, Pinterest, Reddit or X script/API traffic is sent by AnalyticsPro, regardless of configured IDs. The vendor mappings and synthetic previews are reference scaffolding, not executable integrations. There is no verified GTM importable container and no external reporting OAuth/API synchronization. Do not enter live vendor secrets until an eligible use case and deployment have been reviewed. Consent is not a substitute for vendor policy. Do not weaken the lock or repurpose synthetic previews for this catalog.

The module has passed PHP syntax, JavaScript syntax, pure-function smoke tests and provider registration diff verification. The remote repository was inspected via GitHub, but its full checkout and Composer dependencies were not available locally; no Laravel boot, Blade compile, MySQL migration, HTTP route, queue, browser, checkout, payment or live provider end-to-end test was performed. Test on staging before production; zero functionality loss is a release acceptance criterion, not a guarantee.

## Install (staging first)

1. Back up the database and application and create a Git branch. Check `git rev-parse HEAD`. If newer than the baseline, merge the single provider registration instead of blindly replacing `bootstrap/providers.php`. Inspect the diff; the archive contains source-relative paths.
2. Copy archive contents into the repository root (merge directories, do not replace them). No dependency update is required. Add `App\\Providers\\AnalyticsProServiceProvider::class,` to the end of the provider array if merging manually. Do not overwrite unrelated changes.
3. Run the following in the Laravel container or application environment:

```sh
composer dump-autoload
php artisan optimize:clear
php artisan migrate --path=database/migrations/2026_11_29_190000_create_analytics_pro_tables.php --force
php artisan view:cache
php artisan route:list --name=analytics_pro
php artisan test --filter=AnalyticsProPureTest
php docs/smoke-test.php
```

`view:cache` validates Blade compilation, not runtime functionality. For Docker Compose, inspect `docker compose config --services`; the checked repository uses `laravel.test`, so e.g. `docker compose exec laravel.test php artisan optimize:clear` where that is the actual service. No npm build is required by this module (the JS asset is already in `public/analytics-pro/`). Admin CSS relies on existing Bagisto utility classes; rebuild existing assets if utility classes are missing. Do not change the site's working queue driver or Docker architecture just for this module.

4. Ensure a real asynchronous queue connection is configured and a supervised worker consumes the new queue, without replacing existing workers. For a foreground staging check:

```sh
php artisan queue:work --queue=analytics-pro --tries=5 --timeout=30
```

Restart workers after deployment. Job timeout must be shorter than the configured retry-after. With `sync`, jobs run after commit but in the HTTP request; do not use for production. No external requests occur in these jobs. The worker records only persisted Bagisto sales. Queue dispatch failures are isolated and can be reconciled.

5. Grant ACL `marketing.analytics_pro` and `marketing.analytics_pro.credentials` only to the appropriate roles. Review `/admin/marketing/analytics-pro` and Configure > Analytics Pro > General / Integrations. Set master enabled, then optionally enable behavioral collection. It is off by default; sales recording is off until master is enabled. Do not activate on live store before completing the acceptance tests. Clear Blade/config and existing full-page cache after toggling; inspect `php artisan list` for existing cache commands (e.g. `responsecache:clear` when installed). If using external CDN HTML caching, purge affected public pages and ensure `/analytics-pro/*` is never cached.

6. Review privacy policy and legal basis for first-party analytics. The separate optional analytics control appears near the storefront footer only when behavioral analytics is enabled; it is not a substitute for the existing GDPR controls. It does not change existing cart/login/payment cookies. It persists allow/reject in the session backed by a short-lived DB receipt. Unknown/rejected consent never records optional behavior. A user may revoke using the same controls; successful revocation stops subsequent server-side capture. No raw search term, page URL, customer name/email/phone, IP, payment details, or ad identifiers are collected by this module. Order/refund records are necessary business analytics, separate from behavioral consent. Limit access and review retention.

7. Schedule `php artisan analytics-pro:maintain` daily using the existing scheduler or cron. This deletes detailed events and related item rows older than the configured 7–90 days, expires consent receipts, and prunes reserved delivery logs. Minimal transaction hashes are retained for deduplication. `php artisan analytics-pro:maintain --reconcile-hours=24` explicitly reconciles recent orders/refunds (up to 168 hours); it may backfill newly enabled channels with recent records and must be intentionally invoked. Never rely on it to reconstruct historical payment capture dates.

## Event semantics

| Event | Capture path / limitations |
|---|---|
| view_item | Product view-render marker and consented JS, public product ID; no guessed price. |
| view_item_list | Actual rendered card markers; deduplicated per page/filter URL context; batches of <=100. Carousels may contribute other-list impressions; filter changes that do not change the URL do not reset previously seen items. |
| select_item | Delegated same-origin product link matching a rendered card slug; no navigation blocking. |
| add_to_cart / remove_from_cart | Existing cart before/after listeners, persisted quantities and price; configured Buy Now addition emitted for the isolated cart only. Failed multi-step mutations must be checked in staging. |
| view_cart | Cart page marker and mini-cart drawer intersection; verify the drawer layout and visibility in desktop/mobile. |
| begin_checkout | Successful checkout summary response and per-session cart marker. |
| add_shipping_info / add_payment_info | Successful named standard/custom checkout API response; redirects ignored. |
| purchase | Committed order and paid-invoice reconciliation; full invoicing + paid invoice states, or explicitly enabled cash-on-delivery order placement. Not a blanket proof of processor settlement; test your payment methods and use authoritative ledger for finance. |
| refund | Committed Bagisto refund; partial refunds have distinct IDs; not a guarantee money has settled through the gateway. |
| search | Search page displayed, without raw search terms. |
| add_to_wishlist | Existing create-after event. Test cart-to-wishlist pathways separately. |
| order_placed | Committed order, separate from paid purchase. |

Counts are occurrences, not unique visitors. Transaction events use processing time, not guaranteed payment timestamps. Product performance ranks up to 100 products by recorded views; configurable variants are identified by purchased child ID when available and counted once. Currency totals remain separate. Browser views and selections are advisory; no browser request can record purchase/refund revenue. The dashboard includes actual non-cancelled/non-fraud placed order amounts separately; these are not net revenue. No ROAS, CPA, attribution, unique-session conversion rate or vendor reporting are claimed.

## Acceptance test matrix

- Disabled module: all existing pages/checkout and product actions unchanged, no AnalyticsPro browser request or event insert.
- Enable first-party: GET state private/no-store, CSRF validation, separate consent controls; reject/withdraw and verify no new behavioral events, no external network requests. Test cached pages and concurrent visitors; no consent or order data in cached public HTML.
- Product page, category filters/pagination, search, product selection: verify IDs/counts in reports. Try back/forward cache and mobile layout. No duplicate cards; no request waiting on navigation.
- Cart: new line, repeated add, decrement, bulk delete, zero quantity, unavailable product, wishlist, variant, bundle, Buy Now and normal cart; compare actual changes and event deltas. Failed operation must not be reported as successful.
- Checkout: guest and signed-in, custom shipping, payment selection, PayPal Smart Buttons, redirect gateways, cancel/failure, discounts, currencies, order confirmation reload, pending/paid invoices, multiple partial refunds; inspect actual transaction IDs and dedup keys. Verify existing supplier snapshot and checkout order behavior.
- Admin: ACL for all routes, channel separation, credential masked/encrypted, token not in source/session/logs; no external calls. Review debugbar/proxy logging before any credential use. Ensure no secret in error reporting.
- Disable module and clear cache: commerce continues; queue jobs no-op while disabled. Simulate queue/database errors on staging and ensure analytics never breaks business flow. Review errors by class only. Run existing Bagisto regression and browser tests.

## Rollback

Operational rollback: set enabled=0 for each channel and clear app/view/FPC/CDN HTML caches. Stop only the analytics-pro worker. Revert the new provider line and new code/assets on Git. Do not revert other providers or existing order/product data. Preserve analytics tables unless data deletion is explicitly desired. If a full destructive analytics-only rollback is desired after backups and after draining/removing module jobs, run `php artisan migrate:rollback --path=database/migrations/2026_11_29_190000_create_analytics_pro_tables.php --force` only when this migration is the applicable last migration batch; verify with `migrate:status` first. It drops only the module's six tables. Configuration rows in `core_config` may remain harmless; delete only the `analytics_pro.` prefix if explicitly uninstalling after backup. Restore original `bootstrap/providers.php` via Git, not an unrelated version.

## Provider references for future permitted integrations

- Google GA4 ecommerce: https://developers.google.com/analytics/devguides/collection/ga4/ecommerce
- GTM data layer: https://developers.google.com/tag-platform/tag-manager/datalayer
- Meta CAPI parameters: https://developers.facebook.com/docs/marketing-api/conversions-api/parameters/
- TikTok standard events: https://ads.tiktok.com/resources/help/article/standard-events-parameters
- TikTok prohibited data: https://ads.tiktok.com/resources/help/article/how-to-resolve-notifications-of-potentially-prohibited-data-sharing-on-tiktok
- Snap CAPI: https://marketingapi.snapchat.com/docs/conversion.html
- Pinterest event codes: https://help.pinterest.com/en/business/article/add-event-codes
- Reddit events: https://business.reddithelp.com/articles/Knowledge/manual-conversion-events-with-the-reddit-pixel
- X pixel: https://business.x.com/en/advertising/campaign-types/website-conversions

For an independently approved non-sensitive deployment, design GTM as the single browser owner; use separate consent, policy eligibility, payload allowlists, versioned vendor SDK/API adapters, paired event IDs for browser/server deduplication, verified provider responses, retry windows, and independent reporting OAuth. Do not use this file or synthetic payloads to activate tracking on the current sensitive catalog.
