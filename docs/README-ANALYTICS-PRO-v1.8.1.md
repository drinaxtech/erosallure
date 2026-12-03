# ErosAllure Analytics Pro v1.8.1 — consent initialization

Baseline: GitHub `main` at `ce8a0e010bf62d76397b3e9e4581841c8d413eec` (v1.8.0). Only new and modified files are included. The original v1.8.0 physical asset remains available for rollback; do not remove it. No additional Google tag, database migration, Composer update or frontend build is introduced.

## What changed

On authorized sitewide direct gtag.js pages, when the existing optional storage-choice controls are disabled and no valid stored choice exists, the first dataLayer command is:

```js
gtag('consent', 'default', {
  analytics_storage: 'granted',
  ad_storage: 'granted',
  ad_user_data: 'granted',
  ad_personalization: 'denied'
});
```

Before any set/config/event or tag loader, a second default command sets all four signals to denied for the EEA, UK and Switzerland. Google applies the more specific regional default. This is a deliberate regional exception to the requested blanket grant. No new banner or button is added. If the existing optional controls are enabled in Admin, explicit-choice mode continues to apply; disabling the controls does not override a valid, scope-matching, unexpired saved rejection. Legacy GTM and reviewed-page modes retain their previous behavior. The master integration switches, destination IDs and labels, eligibility checks, browser GPC/DNT, and saved opt-outs remain intact.

This is a targeted change to the Google default command, not a guarantee of persistent Google cookies, ad-click attribution, or legal compliance. The existing campaign-metadata filtering, restricted_data_processing, ads_data_redaction, and non-personalization settings are intentionally retained. Click IDs and numeric campaign fields still require genuine saved storage permission for the adapter to forward them explicitly. No enhanced conversion fields or customer identifiers are added. Confirm Google account-level user-provided data collection, automatic events, privacy disclosures, and applicable consent/opt-out rules before deployment. Regional denial is not a substitute for an appropriate consent mechanism where one is legally or contractually required.

References:
- https://developers.google.com/tag-platform/security/guides/consent
- https://www.google.com/about/company/user-consent-policy-help/

## Deploy

Back up the existing changed runtime files or commit your working tree. Extract this archive into the Laravel project root (`/opt/erosallure` in the previous conversation), overwriting the four existing runtime files. Keep old physical assets. Then run:

```sh
cd /opt/erosallure
docker compose exec -u www-data app php artisan optimize:clear
docker compose exec -u www-data app php artisan responsecache:clear
```

Purge cached storefront HTML and analytics JavaScript at the CDN. Reload persistent PHP workers if used. Verify:

```sh
sha256sum public/analytics-pro/google-tag.js public/analytics-pro/google-tag-v1.8.1.js
curl -fsS https://erosallure.com/analytics-pro/google-tag-v1.8.1.js | sha256sum
```

All three hashes should match. In the browser console:

```js
console.table(window.AnalyticsProGoogleTag?.status());
console.log(window.dataLayer?.filter(x => x[0] === 'consent'));
```

Expected: adapter, server and bootstrap versions all 1.8.1, versionMatch true. `googleConsentDefault` is the unscoped initial default; `googleConsentDeniedRegions` lists regional overrides. `storageConsent` continues to report the saved preference-derived permissions, not Google's resolved regional consent status. For an authorized fresh direct-mode session with existing optional controls disabled, the first consent command grants three signals, and the second specifies 32 regional denials. Tag Assistant should resolve granted analytics/ad storage (G111) for eligible non-overridden sessions; EEA/UK/CH visitors without consent remain denied. Saved preferences, GPC/DNT and existing Admin switches may change this behavior. No claim is made that a synthetic click ID is a genuine ad click.

## Validation

```sh
node docs/analytics-pro-v1.8.1-browser-smoke.cjs
php docs/analytics-pro-v1.8.1-policy-smoke.php
```

The ZIP includes complete replacement files, the existing browser suite with updated consent assertions and additional regression checks, a standalone policy fixture, and actual validation output. All six baseline source hashes were verified against GitHub. Purchase and cart dispatch code, order values, dynamic Admin destinations, and lease/de-duplication behavior were not rewritten. Run a real Tag Assistant journey through home, search, product, checkout and success; verify a new eligible order generates one GA4 purchase and one native Ads conversion, and that refreshing success does not dispatch another purchase. Check different regions, saved rejection, and browser opt-out. Local fixture tests do not exercise the live Laravel runtime, Google tag service, CDN, database, or payment gateway.
