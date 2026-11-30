# Analytics Pro 1.6.0 — worldwide GTM page measurement

Upgrade from v1.5.0, verified against GitHub commit `9f0ccedb3e394fb69b57110be16fb3d2618a5aee`. Seven existing application files are replaced. No database migration, npm build or Composer install.

## Root cause and fix

The previous controller returned `eligible=false` and `mayLoad=false` whenever its configured trusted country header was missing or not US. The JavaScript separately rejected `regionUS=false`. Both checks now apply only to the optional US-only mode, not worldwide page measurement. Worldwide mode defaults to ON, is subordinate to the existing module and GTM master switches, and can be disabled using `worldwide_sitewide`. It has precedence over the older US and reviewed-page modes. The original first-party aggregate analytics, legacy opt-in controls (when legacy mode is chosen), and existing US-only optional Ads purchase mechanism remain unchanged.

## Install

1. Back up the seven application files listed in `baseline-git-blobs.txt` or commit your current project.
2. Extract this ZIP into the Laravel project root, replacing those files.
3. Run in the application container: `php artisan optimize:clear`.
4. Clear full-page cache (`php artisan responsecache:clear` if present) and CDN HTML cache, if used. Hard-refresh the browser.
5. Admin > Configure > Analytics Pro > Integrations > Google Tag Manager: keep Enable Google Tag Manager ON, container `GTM-KN6T2RBW`, and Worldwide sitewide measurement ON (default). Keep Enable Analytics Pro ON. The US-only and reviewed-page switches are ignored for worldwide page measurement. No country header or VPN needed for worldwide mode.

## Exact verification

Open `/analytics-pro/google-tag/state?page=home` in a fresh browser session without an opt-out. Expected fields: `configured:true`, `enabled:true`, `worldwide:true`, `sitewide:true`, `eligible:true`, `mayLoad:true`, `mode:"worldwide"`, `reason:"ready"`, `container:"GTM-KN6T2RBW"`. `regionUS:false` is acceptable. `consent:null` is normal; this release does not create a false consent receipt. Do not share the CSRF token. The general `/analytics-pro/state` still has `externalAllowed:false` for detailed external commerce, not the Google page loader.

On the storefront, use DevTools Network (All) and look for `google-tag.js?v=1.6.0` and `gtm.js?id=GTM-KN6T2RBW`. Console: `window.AnalyticsProGoogleTag?.status()` and `window.dataLayer?.filter(x => x.event === 'page_view')`. A loaded status means the script load event fired, not that a tag transmitted an event. A page_view entry means the local trigger was queued, not that GA4 received it.

## Google configuration

Use only a reviewed analytics-only published GTM container. Set Google Tag ID `G-55H4LZVFKK`. Configure `send_page_view=false` to avoid double counting. Create a GA4 event tag with event `page_view` triggered by custom event `page_view`. Use Data Layer Variables for `page_location`, `page_title`, `page_referrer` on the event tag; use generic origin-only URL, title Storefront and empty referrer on the Google tag configuration too. Disable enhanced measurement, Google signals, ad personalization, user-provided data, remarketing, automatic form collection, and unrelated tags. Do not use URL passthrough. Do not install a second independent gtag snippet. The module initializes denied consent defaults before GTM and queues a generic page_view. In automatic modes it supplies origin-only metadata; arbitrary container code can still read the actual page and DOM, so the container must be reviewed. Google advanced consent mode may send limited cookieless pings; reports may be incomplete and normal realtime counts are not guaranteed. Applicable rules and Google policies must permit the chosen measurement. Never override a real opt-out or fabricate consent.

If GTM loads but g/collect does not appear, check the published GA4 tag, its trigger and consent settings, browser tracking protection and network errors. This update cannot publish or verify the user's Google container. No detailed external commerce exports are added; the optional existing standard Ads purchase path remains US-only, subject to its existing checks. All internal events remain unchanged.

## Rollback

Restore the seven backed-up files or revert only this patch using Git, then clear caches. No schema changes to roll back. Alternatively turn Worldwide sitewide measurement OFF to restore the previous US or legacy mode, or turn Enable Google Tag Manager OFF to disable external measurement.

## Tests

Run `php docs/analytics-pro-v1.6.0-controller-smoke.php` and `node docs/analytics-pro-v1.6.0-browser-smoke.cjs`. These use offline stubs, not a running Bagisto application or Google endpoint. Production verification remains necessary.
