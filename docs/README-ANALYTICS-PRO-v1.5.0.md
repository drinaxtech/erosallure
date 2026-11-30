# Analytics Pro 1.5.0 — US sitewide GTM measurement

Baseline: ErosAllure `main`, commit `6be123b9fd100e6fb162f66a8b478db1347ea5bc` (installed 1.4.0). This archive is an incremental patch, not a full application. Back up changed files and use staging first. No SQL migration, new dependency, core checkout replacement or change to internal analytics storage is required.

## Scope

- A new US sitewide mode removes the per-page approvals and extra Google opt-in UI in that mode. All pages using the Bagisto shop layout initialize the local loader; third-party GTM starts on eligible US requests. Query strings and navigation from other shop pages no longer block the new mode.
- The legacy reviewed-page/opt-in mode is retained when the new switch is off. The automatic first-party event pipeline and all historical records are unchanged.
- The US mode uses Google's advanced consent-mode **denied storage defaults**, rather than manufacturing an affirmative consent decision. Google tags may send cookieless pings; complete session reporting, attribution and modeled conversions are not guaranteed. Existing opt-outs, GPC and DNT are respected. Google advertising personalization, Google signals and enhanced matching must remain disabled in the published container.
- An optional standard Ads purchase trigger is provided, with a stable opaque transaction identifier only. It requires a paid eligible order (or existing enabled COD policy), the authorized success page, US mode and a valid configured conversion ID and label. It does not contain order totals, line items, customer information, or raw order IDs. Delayed payments that complete after the customer leaves the success page are not reported by this browser trigger. Google Ads deduplication must use the transaction ID. No GA4 purchase/item payloads or social media tags are implemented here.
- A GTM container is executable third-party code: published tags may automatically collect URLs, referrers, identifiers, page contents or other data. This module cannot certify an arbitrary container or guarantee it does not collect sensitive data. Do not enable measurement on a catalog or page where it is prohibited. Review your Google terms, actual visitor locations, applicable state privacy laws, opt-outs and data disclosures. US targeting does not make all visitors US residents. Standard purchase measurement is separate from enhanced conversions and is off by default.

## Deployment

1. Extract to Laravel application root after backup.
2. Configure trusted country detection. For Cloudflare-proxied deployments, enable IP Geolocation and ensure the origin is accessible only through a trusted edge that strips/replaces client-supplied country headers. Only after that verification add to `.env`:

   ```dotenv
   ANALYTICS_PRO_TRUSTED_COUNTRY_HEADER=CF-IPCountry
   ```

   For another verified reverse proxy, configure its overwritten ISO alpha-2 country header instead. Do not trust arbitrary client headers, browser locale, currency or customer shipping address. Missing, unknown and non-US country results fail closed. This package does not implement geolocation, origin firewall configuration, or a full privacy management platform. CDN caching must bypass `/analytics-pro/*`.
3. Run `php artisan optimize:clear` and clear the Bagisto full page cache (e.g. `php artisan responsecache:clear` if available). Clear CDN cached HTML if applicable. No migration or npm build.
4. In Configure → Analytics Pro → General keep module, anonymous page views and automatic anonymous ecommerce events enabled; keep legacy behavioral analytics disabled if no first-party opt-in controls are wanted.
5. In Integrations → Google Tag Manager, set `GTM-KN6T2RBW`, enable Google Tag Manager, enable US sitewide measurement. Legacy homepage/contact switches are ignored in US mode. Both master switches must be on. Save and clear caches.
6. For optional standard Google Ads purchase measurement, review eligibility first, then set Conversion ID `AW-18598333281`, purchase label `GKHHCLvswcAdEOGWsKRF`, and enable standard Ads purchase conversion. These switches are off by default. Do not enable enhanced conversions, remarketing, customer data collection, or automatic sensitive data capture.

## Published GTM container

- Set up Google Tag ID `G-55H4LZVFKK` (GA4). Set `send_page_view=false` to avoid duplicate automatic pageviews, disable enhanced measurement where it could collect sensitive data, disable ad personalization and Google signals. Do not configure arbitrary third-party tags or DOM/customer data collection. Review all automatic tag behavior, not just explicit `dataLayer` values.
- Configure a custom event trigger named `page_view`; a GA4 event tag named `page_view` uses this trigger. The module pushes one explicit page_view per loaded document. For advanced consent mode, Google tags must support denied defaults; do not force extra storage or override consent states. No guarantee Google Analytics Realtime will display denied-consent pings.
- Optional: configure a Google Ads Conversion Tracking tag for conversion ID `18598333281` (UI may use AW- prefix) and conversion label `GKHHCLvswcAdEOGWsKRF`. Use a custom event trigger `analytics_pro_ads_purchase` and Data Layer Variable `transaction_id` as the transaction ID. Enable restricted data processing for applicable Ads tags. Do not add enhanced conversions or use the event as a GA4 purchase. The module emits no value; use the conversion action's fixed/default value or count only. Do not also paste a standalone gtag.js conversion snippet.
- Publish the reviewed container. This ZIP cannot configure or publish an external Google account.

## Verify

Use a browser actually routed through a verified US edge location (testing from a non-US connection will intentionally be blocked). In DevTools console:

```js
window.AnalyticsProGoogleTag?.status()
window.dataLayer?.filter(x => x.event === 'page_view')
window.dataLayer?.filter(x => x.event === 'analytics_pro_ads_purchase')
```

Expected US result: `status: loaded`, `sitewide: true`, `regionUS: true`, `consent: null` (no affirmative receipt), `storageMode: denied-defaults`. `commerceDelivery` describes whether a pending purchase trigger was available for this page, not confirmation Google received it. Network should include local `google-tag.js?v=1.5.0`, `google-tag/state`, and `gtm.js?id=GTM-KN6T2RBW`. GA4/Ads requests depend on the published container, consent mode, eligibility and ad blockers.

Statuses: `disabled` means module or GTM switch off or invalid ID; `us-region-unverified` means no valid US country signal; `browser-or-saved-opt-out` means the visitor opted out; `conflicting-tag` means another container or data layer is present; `load-failed` means the external script failed. `loaded` only confirms the script loaded, not that Google accepted measurement. Do not share the CSRF token from the state endpoint.

## Rollback

Disable US sitewide and standard Ads purchase switches, or disable GTM entirely. Restore the backed-up changed files, remove the new files if reverting, remove the new `.env` setting if no longer used, and clear caches. No data rollback is necessary. The old configuration keys and first-party events are preserved.

## Offline checks

Run `php docs/analytics-pro-v1.5.0-policy-smoke.php`, `php docs/analytics-pro-v1.5.0-purchase-smoke.php`, `node docs/analytics-pro-v1.5.0-browser-smoke.cjs`. These use stubs/simulated DOM and never request Google. Full Laravel/DB, actual payment gateway and published-container verification remain deployment requirements.
