# Analytics Pro v1.2.0 — anonymous page-view counting

Incremental upgrade for ErosAllure commit `af04ca5d7c866688d18a5bc3911802413cc6c615` (Analytics Pro v1.1.0 installed). All seven replaced application files were compared against the exact GitHub Git blob SHA-1s before editing. No changes to Bagisto core, checkout, payment gateways, storefront theme files, JS bundles, existing event recorder, external reporting, credentials, or previous validation fixes.

## Behavior

- New `page_view` metric: one increment per successful Laravel-handled storefront HTML GET response, aggregated by channel and calendar day (application timezone). No per-visitor event rows, URL, query string, IP, session/cookie ID, customer ID, product ID, referrer or consent receipt is written by the counter. Existing web server logs and store session behavior are not changed.
- The anonymous counter is independent of optional behavioral analytics. It is enabled by default when Analytics Pro's master switch is enabled. The new `anonymous_page_views` switch and the existing master switch can stop the counter immediately for subsequent requests. Existing configuration records are not overwritten.
- To run without Analytics Pro's shopper consent controls, set **Enable Analytics Pro = On**, **Automatic anonymous page views = On**, **Enable consented behavioral analytics = Off**. Save in the channel serving the storefront. Existing consent settings/receipts remain intact; if detailed analytics is enabled again, its original consent controls still apply. The existing Bagisto GDPR/cookie controls are unaffected.
- Purchase/refund and order-placement processing remains as before. Detailed product/cart/search/wishlist tracking still requires opt-in. Do not represent page counts as unique users, sessions, conversions, or consented event totals.
- Counts may include bots and repeat refreshes. HEAD, POST, redirects, non-200 responses, non-HTML, API/admin/analytics endpoints, known appearance preview and explicit prefetch/prerender requests are excluded. Pages served entirely by a reverse proxy, CDN or browser cache without reaching Laravel are not counted. This is HTTP document request counting, not the GA4 browser page-view definition.
- The count is local only. No GTM, pixels, external event uploads or advanced matching are added. The existing read-only GA4 report remains available. Review your privacy disclosures and applicable requirements before deployment; a cookie-free counter is not a blanket legal-compliance guarantee.
- New data table: `analytics_pro_daily_counts` (physical name `tbl_analytics_pro_daily_counts` with your configured prefix). A composite primary key makes concurrent increments atomic. The existing maintenance command prunes aggregate days using the configured retention period; it needs to be scheduled/run as before.

## Installation

1. Back up application files and database; preferably use a staging clone. Confirm that the installed files match `docs/analytics-pro-v1.2.0-baseline-git-blobs.txt` (`git hash-object <path>`). Do not overwrite newer local edits; merge if necessary.
2. Extract this ZIP into the Laravel application root, not public/. No Composer dependencies or JS build are needed.
3. Run in your application PHP container or equivalent environment:

```sh
php artisan optimize:clear
php artisan migrate --path=database/migrations/2026_11_29_230000_create_analytics_pro_daily_counts_table.php --force
php artisan optimize:clear
```

4. In Admin > Configure > Analytics Pro > General, save the three switches described above. Clear full-page cache using your existing cache management workflow (if the Spatie `responsecache:clear` command is available, run `php artisan responsecache:clear`). Reload any long-lived PHP/Octane workers according to your deployment workflow. No new queue worker is required for anonymous counting.
5. Open `/analytics-pro/state` in the storefront. With anonymous-only configuration, expect `moduleEnabled:true`, `pageViewEnabled:true`, `enabled:false`, `allowed:false`, `externalAllowed:false`. The old `enabled`/`allowed` fields refer to optional behavior, not the new counter. Never share the CSRF value.
6. Visit the storefront home, category and product pages. Check Marketing > Analytics Pro, select the correct channel and date range; the anonymous page views card, canonical counts and daily trend will include `page_view`. Verify SQL:

```sql
SELECT channel_code, day, event_name, total
FROM tbl_analytics_pro_daily_counts
WHERE event_name = 'page_view'
ORDER BY day DESC, channel_code;
```

A normal browser refresh that reaches Laravel should increase today's count. The old `tbl_analytics_pro_events` table is not where this anonymous counter writes; no synthetic individual rows are created. There is no historical backfill.

If the state shows false for `moduleEnabled` or `pageViewEnabled`, check saved channel settings:

```sql
SELECT code, value, channel_code, locale_code
FROM tbl_core_config
WHERE code LIKE 'analytics_pro.general.settings.%'
ORDER BY channel_code, code;
SELECT id, code, hostname FROM tbl_channels;
```

If both fields are true but no count appears, check migration status, PHP logs for `AnalyticsPro anonymous page count skipped`, actual storefront response status/content type, application worker reload, and whether a CDN serves requests before Laravel. The middleware deliberately fails open if counting fails.

## Maintenance and rollback

Continue the existing maintenance schedule, or invoke `php artisan analytics-pro:maintain` on the application as appropriate. This prunes the new table along with existing expired records. It does not turn on other tracking. Do not use the optional reconciliation switch unless desired.

To disable only anonymous counting, turn off the new switch; to disable the whole module, use the master switch. For code rollback, restore the seven original files at the baseline commit, remove the new middleware and clear application caches/reload workers. Leave the migration and aggregate table in place to preserve counts and Laravel migration history. Only if deliberately discarding the aggregate data, back up first and use Laravel rollback targeted to the new migration (verify migration batch and path); never roll back the original six Analytics Pro tables inadvertently.

## Validation and acceptance

PHP 8.4 syntax checks for every new/changed PHP source (excluding Blade templates); 20 offline smoke checks using small framework stubs. Run `php docs/analytics-pro-v1.2.0-smoke.php` from the root without Laravel. This verifies the actual eligibility predicate and middleware flow with fake settings/DB/HTTP objects, not a real Laravel database. Full Laravel boot, migration execution, FPC, Blade rendering, concurrent DB writes, storefront checkout and production browser tests are not run in this environment. Test those before deployment. No guarantee of zero functionality loss without regression testing.
