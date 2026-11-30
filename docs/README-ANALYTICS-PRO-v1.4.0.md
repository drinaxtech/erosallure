# Analytics Pro v1.4.0 — restricted live GTM measurement

**Baseline:** `drinaxtech/erosallure` main commit `e517f1498f73bf94d49ac7f80a409ce41dc0f5ff` (v1.3.0). This is an incremental patch, not a full application. Existing automatic first-party collection, purchase/refund recording, retention, configuration values, encrypted credentials, and read-only GA4 reporting are unchanged.

## Scope and limitations

This patch actually loads a configured Google Tag Manager container on separately approved public pages, after the visitor explicitly opts into Google Analytics. It queues one standard `page_view` event into `window.dataLayer`. It does **not** export sensitive browsing, item IDs, searches, cart actions, checkout details, purchases, refunds, or customer information. It does not implement advertising or social pixels. Existing automatic local aggregate counts continue without this optional external consent.

On ErosAllure, the domain itself or even the homepage may disclose sensitive activity. Review the proposed pages and the Google agreement with your privacy/legal team before enabling. If no page is eligible, leave live GTM off. Consent alone does not override provider restrictions. The website operator must also ensure the privacy notice and applicable consent requirements are met. A remotely managed GTM container can execute code and read the page; these local safeguards cannot enforce the contents of a published container. Use a dedicated, reviewed **analytics-only** container; do not publish advertising, remarketing, user-provided data, custom HTML, or DOM/form-reading tags. Do not use GA4 audiences for advertising on this catalog.

## Installation

1. Back up the five modified files (see manifest), and confirm v1.3.0 is installed. Compare the Git blob hashes in `analytics-pro-v1.4.0-baseline-git-blobs.txt` before merging. If they differ, merge changes rather than overwrite.
2. Extract the ZIP into the Laravel root. Do not copy a full older application over it.
3. Run `php artisan optimize:clear` and clear the full-page cache through the deployment's normal procedure (`php artisan responsecache:clear` if available). Restart persistent application workers if applicable. No database migration, npm build, Composer dependency change, or queue restart is necessary specifically for this patch. Existing application queue workers should remain running.
4. In Configure → Analytics Pro → General, keep the master switch and automatic first-party collection enabled as before.
5. In Configure → Analytics Pro → Integrations → Google Tag Manager, keep the saved ID `GTM-KN6T2RBW` only if it identifies the dedicated reviewed analytics-only container. Enable **Enable restricted GTM page measurement** and approve only the eligible homepage and/or contact page. All new switches default OFF. Save. Do not approve pages that disclose sensitive activity. Keep the other existing provider configurations as they are.

## Google Tag Manager setup (required; ID alone does not publish tags)

Use the correct container in https://tagmanager.google.com/ and review every existing tag and trigger. The module does not have permissions to create or publish tags in your Google account.

1. Create a Google Tag for GA4 Measurement ID `G-55H4LZVFKK` (verify this ID in GA4 Admin → Data streams). Use an Initialization trigger and set `send_page_view` to boolean `false`. Disable advertising personalization and Google signals, user-provided data collection, enhanced measurement (including history, forms and outbound clicks), and automatic events that are not approved. Do not link this measurement to ad personalization. Use Google consent-aware tags, and require analytics_storage consent. No Ads or other tracking tags should be present in this container.
2. Create a Custom Event trigger, exact event name `page_view` (no regex).
3. Create a GA4 Event tag with the same Measurement ID and event name `page_view`; attach the Custom Event trigger. Do not add variables from the DOM, referrer, search, customer or commerce objects. Google tags may still collect standard browser/network and page context; page eligibility must be reviewed. No custom customer identifiers or item fields.
4. Review and publish the container. The module initializes the consent defaults to denied and updates only analytics_storage after separate consent; ad_storage, ad_user_data, ad_personalization remain denied. The GTM container must honor these choices.

## Verify

In a normal fresh browser session (without a tag blocker), enter the exact approved URL directly, without a query string or fragment and without a referrer from an unapproved page. If homepage is approved, use `https://erosallure.com/`. If contact page is approved, use the actual Bagisto contact page URL. Scroll to the footer. Select **Allow Google Analytics**. This is a separate optional choice; it does not turn off or on local aggregate statistics. A browser Do Not Track or Global Privacy Control signal prevents the loader. Rejection is saved to the existing Laravel session; permission expires within 90 days or when the session expires, and is bound to the channel and container. Withdraw using the same controls; the page reloads after successful withdrawal.

- Network: `google-tag.js?v=1.4.0` (local), `google-tag/state?page=home` (local), `google-tag/consent` (local POST on choice). After approval and consent: `https://www.googletagmanager.com/gtm.js?id=GTM-KN6T2RBW`. The loader is intentionally absent on all other routes. With the published GA4 event tag, look for Google Analytics `g/collect` requests and check GA4 Realtime. A downloaded GTM script alone is not proof of analytics delivery.
- Console: `window.AnalyticsProGoogleTag?.status()` (shows the state without CSRF token); `window.dataLayer?.filter(x => x.event === 'page_view')`. Expect one page_view from this module, not commerce details. If there is another Google script/container or nonempty data layer, the loader blocks itself to avoid mixing payloads.
- The old `/analytics-pro/state` still returns `externalAllowed:false` for commerce transmission. This is intentional. New diagnostics are `/analytics-pro/google-tag/state?page=home` or `?page=contact`; do not share their CSRF token.
- GTM Preview/Tag Assistant may append query parameters or referrers which intentionally fail the strict URL gate. Do not weaken the gate to test; verify production requests as described, or use a separate non-sensitive test site and container for Preview.
- Verify GA4 reporting with Realtime and the actual network payload. Ensure no unexpected tags fire and there is no PII or sensitive information in requests. If there is any such issue, disable the live switch immediately and unpublish the offending tags. Config changes take effect on subsequent loads; a third-party script already loaded in an open tab cannot be reliably unloaded.

## Source documentation

- https://developers.google.com/tag-platform/security/guides/consent (consent setup)
- https://developers.google.com/tag-platform/tag-manager/datalayer (data layer)
- https://developers.google.com/tag-platform/security/guides/privacy (privacy settings)
- https://support.google.com/analytics/answer/2700409 (advertising features policy)
- https://support.google.com/analytics/answer/13297105 (sensitive information restrictions in privacy guidance)
- https://support.google.com/adspolicy/answer/7475709 (customer data policy)

## Rollback and verification limits

Disable the new GTM switch and clear cached pages for an operational rollback, preserving all other analytics. For a code rollback restore the five baseline files and remove the three new application files. Do not roll back earlier analytics migrations. New core_config rows are harmless if the older code is restored; do not delete existing IDs or historical statistics. Consent is separate from the legacy AnalyticsPro consent records. No live Google request was made during offline testing; real Laravel/MySQL/Bagisto integration, consent UI, production network/CSP behavior, GTM container publication, and payment regressions need staging validation. No guarantee of zero functionality loss or legal compliance is made.
