# Analytics Pro v1.8.0

Baseline: `da222842ebeae30c18a289e0482ecae4589ef9cd` (GitHub main). The attached December 3 capture has 18 GA4 measurement hits, four client IDs, five page-view hits (four documents plus a history change), one GA4 purchase and one native Ads purchase request. Both purchase values are USD 18.30 and troubleshooting reports CONVERSION_FOUND. The separate v1.7.9 template patch is absent from this repository commit.

## Installation

Extract the ZIP into the project root. All runtime files are complete files, not snippets. No git apply step, migration, dependency install or frontend build. Existing v1.7.9 physical assets are not deleted. Do not insert another Google head snippet.

```sh
cd /opt/erosallure
docker compose exec -u www-data app php artisan optimize:clear
docker compose exec -u www-data app php artisan responsecache:clear
docker compose exec -u www-data app php artisan queue:restart
```

Purge any cached storefront HTML and analytics JavaScript from the CDN. Reload persistent PHP workers if applicable. Verify the new physical asset matches the installed file:

```sh
sha256sum public/analytics-pro/google-tag-v1.8.0.js
curl -fsS https://erosallure.com/analytics-pro/google-tag-v1.8.0.js | sha256sum
```

Browser console: `console.table(window.AnalyticsProGoogleTag?.status());` Verify version/serverVersion/bootstrapVersion all 1.8.0, versionMatch true, cartHookInstalled true on a sitewide authorized page. On normal cart success cartSuccessCount increases. If false, check storefront Axios initialization and the new data-ap-google-cart-store attribute. It is provided by Laravel's actual `shop.api.checkout.cart.store` route. The adapter uses the actual `window.axios` exposed by the Shop plugin and matches same-origin POST to that exact endpoint. No extra Google tags or fabricated add-to-cart events. The success interceptor flushes the preexisting server-confirmed queue; a redirecting Buy Now response waits at most 350 ms by timer for dispatch and ACK, then returns the original response even on failure. Timer scheduling is subject to browser throttling. Delivery can still occur on the next page if the loader, network or session is slow; originating coarse group is supplied in the cart request. The previous optional template patch is unnecessary and need not be applied. Existing calls to flushJourney remain compatible.

## Metadata and consent decisions

The previous synthetic /_analytics/... paths are removed from explicit adapter payloads. Actual approved route paths are used; search sorting uses the exact supported order values verified in Product/Helpers/Toolbar.php. On protected product/category/unknown URLs use the actual site origin and a separate `content_group` (product, category, catalog or other) with neutral title. This intentionally trades per-slug page reporting for privacy. Unknown internal referrer paths are similarly reduced to the origin. The adapter does not forward raw customer search text, product slugs, unfiltered query strings, or unrestricted referrers. Report using GA4 Content group rather than Page path alone for protected pages. The actual page title is not exported for sensitive pages. UTM source/medium are allowlisted; numeric UTM campaign/ID requires stored analytics permission; click IDs require stored advertising measurement permission. The provided test identifier TEST123 is not a genuine click and is shorter than the adapter's accepted pattern.

`installRouteTracking`, `syncRoute`, `routeChanged`, `metadata`, `emit` in the adapter coordinate history pushState, replaceState and popstate. The previous safe URL becomes the referrer on real route changes, and later events re-read current metadata. No additional manual history page_view is sent. GA4 Enhanced Measurement remains responsible for its own history page_view. Third-party automatic requests can still include raw page/referrer data independently of this adapter (the supplied capture has an Ads page-measurement request with a raw product referrer). Review Google's automatic history, form and search features separately. If disabling auto history tracking, a separate controlled manual route page_view implementation would be required to preserve SPA page views.

In start(), immediately after initialization of dataLayer and before any set/config/event or loader, the first command is `gtag('consent','default',state.sitewide?storageSignals():DENIED);`. Sitewide consent restoration is now a single default command based on server-validated stored preferences; no initial consent update is needed. With no genuine stored choice, all four remain denied. Existing explicit preference changes still require consent update; legacy reviewed-page mode retains its existing opt-in handling. No new popup or automatic consent grant. RDP and redaction protections are retained, with existing Admin-controlled RDP relaxation after explicit advertising-storage opt-in. ad_user_data and ad_personalization remain denied. Google signals and personalization remain disabled. This does not implement blanket G111 or promise persistent client IDs for denied users.

## Catalog and checkout behavior

ShopController::collect uses the verified visible-product selection and batch-loads product price indices. For simple and indexed configurable products it uses the Bagisto type API getMinimalPrice and core currency conversion; the latter is a displayed minimum, not a selected variant quote. All displayed amounts round to two decimals. If any row has no authoritative price, retain the valid impression counts and omit the uncertain prices/total. Actual cart and order prices continue to be used by the existing Commerce and GooglePurchase logic. External product IDs remain generic and raw search terms are not exported. Use existing first-party product/category reports for actual SKU/category performance. External price reporting does not provide per-SKU Google reporting. The purchase service, order eligibility, transaction hash, dispatch lease, acknowledgements and unchanged-cart 30-minute checkout guard are byte-for-byte unchanged. That guard avoids refresh loops and allows a changed cart; it is not one event on every reload.

## Test plan

1. Confirm all three versions match. On a fresh session with no stored permission, expect G100 and no forced storage. Test a genuine saved preference separately (where permitted and enabled); inspect first consent default and tags, not a fabricated user grant.
2. Search and change sort to price-asc; expect `/search?sort=price-asc` in subsequent list/selection events and `/search` as previous filtered referrer. No additional adapter-owned history page_view. Protected page groups use the origin plus content_group.
3. On normal successful cart add, see cartSuccessCount increase and prompt queue delivery; failed adds produce no new event. Buy Now can fall back to checkout delivery if 350 ms is insufficient.
4. Inspect view_item_list and view_item with indexed simple/configurable products. Confirm each line has quantity 1; prices are actual displayed/minimum prices when known. The actual variant amount comes from the cart.
5. Confirm single begin_checkout for unchanged cart on refresh; changed cart is eligible. Confirm shipping/payment labels and the same one native Ads conversion plus one GA4 purchase for a new eligible order. Refresh success and check no second purchase. Do not change conversion IDs, labels or Google conversion settings via a code writer. Verify only one intended purchase action is Primary in Google Ads separately.

## Validation and limitations

125 original PHP fixture checks, 43 simulated browser scenarios, 7 new catalog controller fixture checks, 1 existing category SQL fixture (SQLite). No live Laravel/MySQL, CDN, browser cookie or payment gateway validation. The price tests stub Bagisto model APIs; no live database prices verified. The actual latest GitHub source blob hashes were compared to the local baseline for every modified existing runtime file. No absolute zero-regression or exactly-once delivery guarantee under arbitrary infrastructure failures.
