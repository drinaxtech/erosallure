# Analytics Pro 1.7.7 — purchase dispatch coordination

## Baseline and evidence

Based on ErosAllure main commit `c0ffcb081ec75a7a9f9f8f764c189ef79e282e58`. All four replaced runtime files were independently matched to their Git blob hashes before editing. Apply over the complete current baseline (not a clean Bagisto install).

December 1, 2026 Tag Assistant capture: GA4 container messages 64 and 79 contained two actual purchase hits with the same transaction ID and USD 18.30 value; corresponding conversion commands 65 and 80 targeted the same Ads action. The dedicated Ads container recorded one actual matching conversion hit at message 78 (success page); Google troubleshooting returned `CONVERSION_FOUND`. The earlier checkout conversion command had no associated dedicated Ads hit. The duplicate occurred across two documents, beyond the scope of the adapter's existing in-memory `seen` set.

## Changes

- Give the ordinary order-success page first opportunity to dispatch. An eligible placement context is still remembered immediately, but background recovery from checkout or another page waits up to 12 seconds from the latest server-authorized handoff. An authorized success snapshot or its valid session-bound token does not wait. The page hint alone does not authorize an order.
- Use a 15-second server-side atomic `Cache::add` lease scoped to the existing opaque transaction ID. One document can receive the pending purchase payload; competing documents retry. Reuse the owner token for follow-up requests from that document. Check existing durable per-destination acknowledgments again after acquiring a lease. Lease expiry permits retry if the owner disappears; no database migration or browser storage is required.
- Stop polling and issuing purchase events on pagehide, ignore late responses, and send any pending acknowledgment as an acknowledgment-only request. Fresh snapshots retain the existing immediate success dispatch; expired snapshots are revalidated. State endpoint time calibrates browser lease checks.
- Keep existing Admin-managed destinations, GA4 and Ads event parameters, value formulas, invoice/COD eligibility, session-bound order placement recovery, first-party analytics, consent defaults, opt-out behavior, direct Google/GTM modes, and worldwide configuration. No integration settings or existing transaction records are modified. The existing acknowledgment means locally queued, not verified Google receipt.

## Changed runtime files

- `app/AnalyticsPro/Services/GooglePurchase.php`
- `app/AnalyticsPro/Http/GoogleTagController.php`
- `public/analytics-pro/google-tag.js`
- `resources/views/analytics-pro/bootstrap.blade.php`

All other files in the archive are release documentation and offline regression tests.

## Install

Back up the four files. Extract over the project root. Deploy the PHP and JS files together. From `/opt/erosallure`:

```sh
docker compose exec -u www-data app php artisan optimize:clear
docker compose exec -u www-data app php artisan responsecache:clear
docker compose exec -u www-data app php artisan queue:restart
```

If applicable, reload persistent PHP application workers/OPcache and purge CDN cached HTML/JS. No new dependencies, migrations, builds, changes to Admin settings, or resetting deduplication keys. Existing orders must not be replayed for testing.

## Verification

With a fresh legitimate eligible order, use Tag Assistant to follow checkout through success. Count actual `hitInfo` entries and unique event commands across documents, rather than summing mirrored commands across both container timelines.

- Normal checkout: no purchase or conversion command before success navigation; one GA4 purchase and one dedicated Ads conversion for the same transaction on the success page. GA4 and Ads values follow their existing separate formulas.
- Verify the real Ads action returns `CONVERSION_FOUND` and that the label and transaction match. A GA4-associated measurement request is not the dedicated Ads conversion.
- On success, `console.table(window.AnalyticsProGoogleTag?.status())`: expect version `1.7.7`, `ga4PurchaseDispatchCount: 1`, `adsDispatchCount: 1` (when both eligible), `purchaseDispatchCount: 2` (one per destination), and `purchaseReason: already-dispatched` after acknowledgment. The counters are document-local; do not assume they verify Google ingestion. A recovered purchase already dispatched on an earlier document may show zero on success.
- `awaiting-success-page` and `dispatch-in-progress` are temporary wait states, not errors. `deliveryProtection: lease` indicates cache reservation coordination; `unavailable` means cache reservation failed and delivery retained its prior best-effort behavior. The opaque owner token remains first-party only.
- Repeat the offline tests from project root, if PHP/Node are available:
  `php docs/analytics-pro-v1.7.7-smoke.php` and `node docs/analytics-pro-v1.7.7-browser-smoke.cjs`.

## Tradeoffs and limits

The 12-second priority and 15-second lease are internal coordination defaults, not Google account settings. A delayed or failed navigation may delay recovery, and an abandoned lease can postpone another document's dispatch until expiry. Neither changes order placement, payment, or page rendering. Shared atomic cache storage across application workers is necessary for cross-document coordination; on a cache exception the existing durable acknowledgments remain and dispatch fails open to preserve measurement availability. This reduces duplicate dispatch under normal conditions, not a guarantee of exactly-once network delivery under cache loss, mixed-version deployments, crashes, or acknowledgment failure. The unchanged Google transaction ID remains a downstream deduplication safeguard. There is no confirmation of real Google ingestion in offline fixtures. No production deployment, live purchase, gateway operation, or database migration was performed. The browser tests are VM simulations and the PHP tests use framework/data fixtures, not an installed Laravel runtime. Do not claim zero possible regressions or complete legal/policy compliance solely from these tests.

## Rollback

Restore the four backed-up runtime files from commit above and clear caches as during installation. There is no schema or configuration rollback. Temporary dispatch leases expire automatically; do not clear persistent transaction acknowledgment keys.
