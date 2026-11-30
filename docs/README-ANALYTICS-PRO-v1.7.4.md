# Analytics Pro v1.7.4 — Worldwide GA4 and native Ads purchase delivery
Baseline: drinaxtech/erosallure main commit 7eae1fa61e731686cea183a87c2395b0409e159e (v1.7.3). All six modified source files matched the Git blob hashes in the baseline manifest before editing.

## Change
Worldwide sitewide mode now takes precedence for both GA4 and standard Ads purchases. The shared GoogleTagPolicy::adsReason decision is used in the state endpoint and in the server purchase inspection/acknowledgment. No country header or US toggle is required in worldwide mode. US-only mode is still available when worldwide is off; it still requires a trusted header. Legacy reviewed-page mode is unchanged. Existing enable switches, credentials validation, session-bound order authorization, paid invoice or explicitly enabled COD eligibility, actual amounts, destination-specific deduplication, privacy signals and saved opt-outs remain intact. No DB schema changes or new Google destinations.

## Install
Back up the six existing files in the manifest, then extract the archive into the project root. On the ErosAllure Docker host:

```sh
cd /opt/erosallure
docker compose exec -u www-data app php artisan optimize:clear
docker compose exec -u www-data app php artisan responsecache:clear
docker compose exec -u www-data app php artisan queue:restart
```

Clear CDN cached HTML/JS if present. Confirm google-tag.js?v=1.7.4 in browser Network. Restart long-lived PHP workers if applicable. No migration/build required. Roll back by restoring backed-up source files and clearing caches.

## Settings
Admin > Configure > Analytics Pro: enable Analytics Pro, anonymous pageview/ecommerce, Google measurement, worldwide sitewide measurement, direct Google tag, journey/purchase delivery. Google Ads: enable standard Ads purchase conversion, ID AW-18598333281, label GKHHCLvswcAdEOGWsKRF. GA4 ID G-55H4LZVFKK. Existing IDs/settings are not overwritten by this patch. US sitewide may be OFF in worldwide mode. COD counting on placement is optional and must be an intentional business decision. No country header needed in worldwide mode.

## Verification
On the storefront run `console.table(window.AnalyticsProGoogleTag?.status())`. Expected version 1.7.4, adsScope worldwide, adsReason ready, commerceDelivery true, directGoogle true, journeyEnabled true, loaded true; regionUS can be false. Do this before placing an order. Read-only order check: `docker compose exec -u www-data app php docs/analytics-pro-v1.7.4-diagnose.php ORDER_NUMBER`. Verify eligibility_reason, actual values, ads_id_label_valid, and worldwide_mode_enabled. An eligible fresh order should generate one GA4 purchase and a dedicated conversion command addressed to AW-18598333281/GKHHCLvswcAdEOGWsKRF. Tag Assistant capture is needed to verify actual network hit and Google Ads reports for ingestion/attribution. Do not manually fire conversions or reset dedup keys. No historical order replay is implemented.

## Consent and privacy
Worldwide mode does not add an Analytics Pro opt-in prompt. It retains all four denied Google consent defaults, restricted data processing, redaction, disabled signals/personalization and honors opt-outs. Google's advanced consent mode may send cookieless pings while consent is denied; it is not an exemption from laws, platform consent rules or sensitive-data restrictions. Use worldwide external delivery only where permitted. If consent is required for the intended processing, obtain it or keep external delivery disabled; first-party aggregate analytics remain separate. Enhanced Measurement should be reviewed/disabled to avoid additional automatic data collection. Denied storage limits attribution and does not guarantee individual conversions or complete sessions in reports. No fake granted consent or consent bypass is included. Google tags can collect additional page context; generic item masking is not a guarantee of anonymity.

## Validation limits
PHP fixture and simulated browser tests are offline, not a real Laravel/Bagisto, DB or Google test. No deployment, live Google receipt or configuration changes performed. Tests included in docs. Prior v1.7.3 purchase flow is preserved.
