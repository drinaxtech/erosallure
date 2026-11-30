# Analytics Pro 1.7.5 — Ads destination configuration repair
Baseline: 701980a3d807672b7f7a5c91029d06663dc8ad1c (main). The four changed existing files were verified against their Git blobs before editing.

## Evidence
Latest Tag Assistant export `(5).json`: 91 messages, five page groups, 23 GA4 hits and one GA4-associated measurement/conversion hit. One GA4 purchase, message 89, USD 53.69, quantity 2, weighted price 26.845, tax/shipping zero. No dedicated AW-18598333281/GKHHCLvswcAdEOGWsKRF hit. All five captured config commands are GA4. Ads troubleshooting status CONVERSION_PENDING. The export cannot identify whether the production Ads enable flag, ID, label, stale deployment, or an unobserved tag failure is responsible. An earlier server diagnostic showed the Ads enable flag off; version 1.7.4 does not change saved settings. This release gives separate reasons and a deterministic operator command to apply the requested Ads settings to the right channel. The working purchase delivery and worldwide eligibility remain unchanged.

## Install and configure
Back up the four existing source files in the manifest. Extract into project root. In Docker:

```sh
cd /opt/erosallure
docker compose exec -u www-data app php docs/analytics-pro-v1.7.5-configure-ads.php
docker compose exec -u www-data app php docs/analytics-pro-v1.7.5-configure-ads.php --apply
docker compose exec -u www-data app php artisan optimize:clear
docker compose exec -u www-data app php artisan responsecache:clear
docker compose exec -u www-data app php artisan queue:restart
docker compose exec -u www-data app php docs/analytics-pro-v1.7.5-configure-ads.php
```

The script is dry-run by default; save its previous values for rollback. If more than one channel exists it lists codes and requires `--channel=CODE` on both runs. Select the ErosAllure storefront channel. The apply command explicitly writes four channel-scoped configuration values: worldwide_sitewide=1, standard_purchase_enabled=1, conversion_id=AW-18598333281 and purchase_label=GKHHCLvswcAdEOGWsKRF. It rejects ambiguous rows and aborts on unmet prerequisites; uses Laravel's DB connection/prefix, no literal tbl_ prefix. It does not touch GA4 settings, order eligibility, COD, transaction keys, privacy preferences, other channels or orders. Do not run concurrently with admin configuration writes. No migration or build required. Purge CDN caches and restart long-lived workers if used. To roll back settings use the recorded previous values in the Admin panel (if a row was absent, remove only the newly created row with appropriate DBA review); restore backed-up files and clear caches.

## Verify without another order
Open storefront and use `console.table(window.AnalyticsProGoogleTag?.status())`. Expected version 1.7.5, worldwide true, adsScope worldwide, adsSwitchEnabled true, adsIdValid true, adsLabelValid true, adsReason ready, commerceDelivery true, adsConfigQueued true, loaded true. The latter indicates local config queued, not Google receipt. Then verify a fresh eligible order produces a GA4 purchase and separate conversion to the AW ID/label; ga4PurchaseDispatchCount and adsDispatchCount should each be 1 on the success page. Counters are local dispatch evidence, not network confirmation. If Ads is not ready, separate reasons now identify switch, invalid ID, invalid label, mode or opt-out. No country header required in worldwide mode. Do not manually trigger a conversion or clear deduplication keys.

## Other findings
Six page_view hits for five page groups (one automatic history-change hit); disable history measurement in the Google data stream if not desired. Two begin_checkout events have different values (35.39 and 53.69) and appear in different page groups; this does not prove an identical event was duplicated. One add_to_cart at 18.30, final checkout/shipping/payment/purchase 53.69. No form_start in this capture, but Enhanced Measurement tags still appear. Review/disable unnecessary automatic measurement in Google; not changed by this patch. Generic item prices are weighted averages; search terms and actual catalog identity intentionally omitted. No new popup, denied storage defaults and opt-outs retained. Use external measurement only where permitted; advanced consent mode is not a legal exemption and does not guarantee full attribution.

## Validation
67 PHP fixture checks and 11 simulated browser scenarios passed. PHP and JS syntax checked. The CLI repair was syntax-checked against the repository's configuration schema and retrieval logic but not executed on a live database. No deployment, live payment test, Google receipt or actual server config verified here. The configuration write is performed only by the operator using --apply.
