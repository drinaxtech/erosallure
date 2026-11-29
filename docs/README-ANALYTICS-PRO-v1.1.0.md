# Analytics Pro v1.1.0 — reporting and tag diagnostics upgrade (staging candidate)

Baseline: ErosAllure `main` commit `2a895e1c4a25a315b751a06354f561aee05a35e5`, Analytics Pro 1.0.0 plus the retention and validation patches. This is a differential update, not a fresh install. Existing first-party capture, checkout, consent, queue, tables and provider credentials are unchanged. The original GA4 ID validation and retention validation are retained.

## Scope

- Read-only, aggregate GA4 reporting through the real Google Analytics Data API (`runReport`) using a dedicated service account. No storefront events are uploaded. The GA4 Measurement ID is not the numeric Property ID.
- A loopback-only synthetic GTM diagnostic laboratory: loads an explicitly selected separate test container on request and pushes all 12 canonical events with invented products. This is not deployed in the storefront and does not prove any vendor tags are configured.
- Clarified Admin integration status, without changing the existing lock.
- No live storefront GTM, Google Ads, Meta, TikTok, Snapchat, Pinterest, Reddit or X event delivery on this sensitive catalog; no CAPI, advanced matching or external conversion upload. No new per-provider live switches, GTM import or other external reporting APIs. This patch does not fulfill the full live seven-platform integration request. It does not replace the first-party analytics implementation.

The store sells intimate products; URLs, product IDs, browsing and purchases tied to browser/device identifiers can reveal sensitive information. The current storefront policy gate is unchanged. Review provider restrictions and obtain an independent assessment before designing live event transmission. A consent banner alone does not authorize sharing prohibited data.

## Install

1. Confirm the installed version includes both earlier fixes. Back up the project; use a staging branch. Compare the changed files with `docs/analytics-pro-v1.1.0-baseline-sha256.txt` before copying. Merge local edits if hashes differ.
2. Extract the patch at the project root, retaining the directory structure. Do not overwrite the existing .env, remove the original module, or replace entire directories.
3. Run `php artisan optimize:clear` and `php artisan route:list --name=analytics_pro` in the actual application environment. Verify the POST `admin.marketing.analytics_pro.google_report` route. No npm build, new dependency or migration required. PHP/Guzzle/OpenSSL are already used by the application.
4. Open Marketing → Analytics Pro, select the channel and period, and click Load Google report. The button is available independently of the behavioral tracking switch; authorization requires existing `marketing.analytics_pro` permission.

## Configure GA4 read-only reporting

1. In GA4 Admin → Property details verify the numeric property ID (not the stream ID, measurement ID or Ads account ID); save it in Configure → Analytics Pro → Integrations.
2. In a Google Cloud project enable the Google Analytics Data API. Use a dedicated service account with least privilege. Add its email to the GA4 property's access management with Viewer access. Obtain a service-account key only if allowed by your organization's policy. Prefer a managed secret mount; do not email, paste into chat, commit or upload keys.
3. Mount the JSON key file read-only outside every document root, e.g. `/run/secrets/analytics-pro-ga4.json`, accessible by the PHP worker. Add to your existing `.env`:
   `ANALYTICS_PRO_GA4_SERVICE_ACCOUNT_FILE=/run/secrets/analytics-pro-ga4.json`
   Run `php artisan optimize:clear` again. If using config caching, rebuild it with your normal deployment process.
4. Select the report period (7, 30 or 90 completed days ending yesterday). Requests authenticate to fixed Google endpoints with scope `analytics.readonly`. The report contains active users, sessions, views, ecommerce purchases and purchase revenue in property currency; no order IDs, customer IDs or URL dimensions are queried or submitted. Report data is not combined with Bagisto sales. No automatic refresh, cron, or network requests in storefront or checkout.
5. If the report fails, verify key readability, correct property ID, API enabled, Viewer access, time synchronization and outbound connectivity. GA4 reports only show data already collected by the property. Empty data does not indicate that the tracking script has been installed. Existing Measurement Protocol secret is not used for reports. Disable proxy/APM/debug instrumentation that records outbound authorization headers or OAuth bodies. The module uses a direct Guzzle client without application HTTP request events, avoids raw provider error messages and does not persist tokens.

## GTM synthetic laboratory

Run locally, not in the shop:
```
cd docs/analytics-pro-test-lab
python -m http.server 8765 --bind 127.0.0.1
```
Open `http://127.0.0.1:8765/`. Use a separate test GTM container and test GA4 property, not a production container. Review the test container to ensure no production or advertising destinations are present. Select the checkbox and load the container. The lab has no integration with the store, and refuses execution on non-loopback hosts. Use Chrome DevTools Network (`gtm.js`, and `g/collect` only if your test container contains a configured GA4 tag). Select a test event and push it. In GTM, configure your test Google tag and GA4 event tags; use the standard ecommerce data layer fields, and a trigger for the synthetic event names. The lab keeps ad consent denied and is not a substitute for the container's own tag consent enforcement. Reload to stop testing. No customer data is used by the lab. A script onload status proves download only, not successful tag configuration or event receipt. Do not host this tool in the storefront.

## Validation and rollback

PHP and JS syntax checks and offline report/JWT tests are included. They do not prove live OAuth access, API quota, route registration or production deployment. Run `php docs/analytics-pro-reporting-smoke.php` for offline checks. No Laravel/MySQL runtime or actual Google credentials were available for full testing. Test existing admin ACL, first-party event collection, order/refund flows, cache behavior, correct and incorrect property access and queue operation before release.

To roll back, restore the modified files from the baseline (the manifest lists them), remove the new files, remove the new environment variable and key mount, and run `php artisan optimize:clear`. No database rollback needed. The existing module continues to operate. Rotate or revoke the dedicated service account key when no longer needed.

## Reference documentation

- https://developers.google.com/analytics/devguides/reporting/data/v1/quickstart
- https://developers.google.com/analytics/devguides/reporting/data/v1/rest/v1beta/properties/runReport
- https://developers.google.com/identity/protocols/oauth2/service-account
- https://developers.google.com/tag-platform/tag-manager/datalayer
- https://support.google.com/analytics/answer/13297105
- https://help.x.com/en/business-and-advertising/policies-for-conversion-tracking-and-custom-audiences
- https://ads.tiktok.com/resources/help/article/how-to-resolve-notifications-of-potentially-prohibited-data-sharing-on-tiktok
