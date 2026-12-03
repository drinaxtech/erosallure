# Analytics Pro v1.7.9

Baseline: `drinaxtech/erosallure` main at `9de2aee722d1b98d20c73bed2e86529819515448`.

## Scope and important limitations

The December 3 uploaded capture is a **three-page** journey (home, checkout, success). It has 12 GA4 collection hits, one GA4-associated Google measurement/conversion request, three Ads page measurement requests and one native labeled Ads conversion. Purchase $35.39 USD, matching opaque transaction ID, one application purchase and one application conversion, `CONVERSION_FOUND`. The captured Set/config commands use the old homepage/Storefront values despite v1.7.8 being in the repository. The export does not establish whether the stale version originated in HTML, CDN, deployment or PHP workers. Do not assume this update is deployed until the checks below pass.

This release does not grant consent on behalf of visitors or export individual adult-product identifiers, product titles, sensitive search text, arbitrary URLs or customer data to Google. It does not change the Admin-controlled Google IDs, label, regional eligibility, opt-out handling, explicit storage preferences or add a popup. Optional existing v1.7.8 storage controls remain governed by their existing settings. In direct mode, gtag.js remains the only loader; legacy GTM compatibility is not removed. No new conversion action, additional tag, enhanced matching or personalization is added. Google policies and applicable privacy obligations remain the merchant's responsibility; cookieless hits do not prove compliant processing or ad attribution.

The adapter still uses one manual page view with `send_page_view:false` to avoid an uncontrolled automatic initial page view sending sensitive paths/query parameters. Known storefront paths are used for home, search (without raw query), cart, checkout and order confirmation; product/category pages use non-identifying reporting paths. Coarse allowlisted UTM source/medium and approved referrer origins are retained for existing cookieless measurement. Finer numeric campaign IDs and click IDs continue to depend on existing explicit storage choices. No arbitrary search terms or campaign text are sent. Google-generated automatic events (including history and form tracking) are configured separately in GA4; review them and disable unnecessary ones. This release does not guarantee automatic history hits have the same sanitized fields or add a second SPA listener.

Real SKU, name and order-line totals are available in merchant-only first-party data; use Analytics Pro's product/category report and the read-only order audit below. `store_item` remains a generic external identifier; the new serializer preserves each actual line's quantity and verified monetary amount, so 18.30 + 35.39 is not flattened into 2 × 26.845. Item-level GA4 reports cannot distinguish products. Unpriced catalog lists preserve one anonymous row per validated product; a simple product's one-unit final display price is resolved through Bagisto's actual type API on single-product `view_item`/`select_item`. Configurable views without a selected variant and unpriced list impressions do not get invented prices. No raw `search_term` is sent.

## Install (all changed and new files only)

The package contains full replacements for Analytics Pro source files plus a minimal patch for two existing storefront add-to-cart success handlers. The patch was derived from exact GitHub source at the above commit. Do not overwrite the entire product templates with an old copy. Run the patch check before applying, and do not force it if the local templates differ. Back up your local changes or use a clean release branch.

1. Extract the ZIP at your repository root. The following command applies the two verified source hunks (required for prompt cart-success polling and the explicit source hint; the server-side recording works without them):

```sh
cd /opt/erosallure
git apply --check docs/analytics-pro-v1.7.9-cart-hooks.patch && git apply docs/analytics-pro-v1.7.9-cart-hooks.patch
```

If the patch is already applied, `git apply --reverse --check docs/analytics-pro-v1.7.9-cart-hooks.patch` will check that. If neither check passes, stop and compare the local files against the recorded baseline. Do not run a forced patch.

2. Clear Laravel/FPC caches, and purge the CDN's cached HTML and old analytics assets:

```sh
docker compose exec -u www-data app php artisan optimize:clear
docker compose exec -u www-data app php artisan responsecache:clear
docker compose exec -u www-data app php artisan queue:restart
```

Restart persistent PHP workers if your hosting stack requires it. No migrations, composer update or frontend build are necessary. The new physical asset names `google-tag-v1.7.9.js` and `analytics-v1.3.1.js` avoid CDNs reusing a cached path regardless of query-string versioning. Stable old asset paths are also updated for compatibility with old HTML. No duplicate loader is installed.

## Deployment gate: do not place another test order yet

Verify the browser Network panel loads the versioned JS file, then run:

```js
console.table(window.AnalyticsProGoogleTag?.status());
```

Expected `version`, `serverVersion`, and `bootstrapVersion` all `1.7.9`, `versionMatch:true`. A mismatch means the deployment is incomplete or cached. It does not deliberately shut down existing tracking. Check all three values on home and checkout. The versioned asset and stable asset should have identical SHA256:

```sh
sha256sum public/analytics-pro/google-tag.js public/analytics-pro/google-tag-v1.7.9.js
curl -fsS https://erosallure.com/analytics-pro/google-tag-v1.7.9.js | sha256sum
```

Compare the served asset hash to the local file hash. Check the actual browser network request too; a terminal fetch can take a different CDN path. The state endpoint is same-origin and no-store; do not paste its full response (it contains a CSRF token).

## Exact event hooks / builder

See `analytics-pro-v1.7.9-event-hooks.md` for the centralized initialization and each event's actual code location, not a second head tag.

- `GoogleJourney::lines()` keeps one anonymous line per source item. It strips all identifiers and arbitrary fields, checks positive integer quantities, rounds actual net unit amounts to two decimals and verifies sum of rounded line price × quantity equals the merchandise value. On mismatch (e.g. a fractional-cent discount), the real total and quantities remain; ambiguous prices are omitted, not fabricated. Legacy buffered multi-unit aggregate entries without prices are not assigned a fake mean price.
- Bagisto `Commerce::beforeAdd` and `afterAdd` are already called by `checkout.cart.add.before/after` in `AnalyticsProServiceProvider`; `afterAdd` records the actual delta only after cart mutation. The view/card hooks request a prompt poll when the actual API response reports success. They never construct a second `add_to_cart`. Immediate Buy Now navigation can still deliver the queued event on checkout; its known original page group is preserved, and navigation is never delayed for tracking.
- `CheckoutObservation` counts Google `begin_checkout` once per cart snapshot for 30 minutes. The guard is independent of buffer acknowledgments. Changed contents or a new cart allow a new checkout start. Existing first-party page counts and legacy behavior remain unchanged.
- `Recorder` passes only safe enumerated list context, fulfillment and payment labels into the Google bridge. Current free shipping and known payment codes are supported; no user-selected address or arbitrary strings.
- `GooglePurchase` uses saved order items (`qty_ordered`, `price`, `discount_amount`), actual order currency, `grand_total`, `shipping_amount`, `shipping_discount_amount`, and `tax_amount`. In this repository the cart grand total includes shipping price minus shipping discount, and tax_total includes shipping tax. Merchandise value is grand total less net shipping and total tax. Both Google destinations use the same merchandise basis, a deliberate change from the old Ads gross order total when shipping or tax was nonzero. GA4 sends net shipping and actual tax separately. The opaque HMAC, order eligibility, recovery context, lease, separate durable acknowledgments and all payment/checkout controllers remain intact. No replay of historical orders.

## Read-only order audit

```sh
docker compose exec -u www-data app php docs/analytics-pro-v1.7.9-order-audit.php ORDER_NUMBER
```

Replace `ORDER_NUMBER` with the real order increment number shown in Admin. This prints real order line SKU/name/price/quantity, discount, net shipping, tax, grand total, reconciled anonymous export lines, the same HMAC and local acknowledgment flags. No personal customer fields, network delivery or database mutation. Keep output private. The earlier 53.69 example cannot be verified against the production order without this audit; the uploaded current test is 35.39.

## Test plan

1. Fresh private window; `https://erosallure.com/?gclid=TEST123&utm_source=test&utm_medium=cpc`. Confirm version match, one page view and no purchase. The generic source and medium should be present. `TEST123` is a fake/short ID, not proof of real attribution. Raw private paths/terms must not appear in explicit application event parameters. Default denied mode still reports G100, may have changing CID and no analytics/ad cookies. These are expected privacy limitations, not proof of a deployment problem. If existing optional storage permissions are explicitly granted by a visitor, check the consent update before config on subsequent pages, cookie availability and CID continuity. G111 and click cookie creation are not promised without valid permission or a valid click ID.
2. View a list, select and open a product, and add to cart (normal addition, not Buy Now). Verify one addition after successful mutation, no addition on a failed response; wait for the immediate poll. View list should contain separate generic entries with quantity/index and list name, no catalog IDs. For a simple product verify the final display price; a configurable product without a resolved selection must not get a fake price.
3. Add two distinct products priced 18.30 and 35.39 before discounts. Start checkout. Expected two quantity-1 lines, total 53.69 USD; reload unchanged checkout and confirm no second begin_checkout within 30 minutes. Test free shipping and each configured payment method. Shipping and tax must agree with the real order. Complete a real eligible test order, verify one GA4 purchase and one native Ads conversion, matching transaction ID, merchandise value and currency. If discounts or tax apply, use the order audit, not the example totals. Refresh success page, confirm no new dispatch. Test a separate subsequent order to ensure it is not suppressed.
4. On search sort/pagination, inspect history-generated events and Enhanced Measurement settings. The app keeps existing manual initial page views; Google-side history tracking can still send additional events. Do not count genuine route changes as duplicate initial page views. Disable unnecessary GA4 form tracking and raw URL/search collection in Google settings. This release does not take over GA4's browser history detection.
5. In Google Ads Goals > Summary, check whether native Purchase or imported GA4 Purchase is Primary. Use one intended primary action; if the native action is Primary, set the imported action Secondary where appropriate. A GA4-associated `/measurement/conversion` ping is not a second native tag or proof that two conversions were credited. Check actual Google Ads reporting and attribution separately. Do not change the Admin-configured IDs or label.

## Validation and rollback

The offline PHP and browser VM tests simulate both destination delivery, deduplication, missing/failed endpoints, stored preferences, opt-outs, cart line pricing, source hints and checkout refresh. They do not run a real Laravel/Bagisto/MySQL instance, payment processor, CDN, Google network or a real Vue/browser checkout. The added order audit is syntax checked only. The two template hunks are verified against the fetched repository and checked with git apply against context fixtures, not against your production working tree. Back up the working release. Rollback by restoring the modified sources to the exact baseline commit, reversing the patch if applied, deleting the newly versioned assets if necessary and clearing/purging caches. Do not delete existing transaction keys or consent preferences. Zero production functionality loss and exactly-once ingestion cannot be guaranteed by offline fixtures.
