# Analytics Pro 1.7.6 — Admin-only settings and confirmed-order handoff
Baseline: GitHub main `6e5094f6eac0b2a79cadf54264de7ff94a7ae7e1`. Changed/new files only.

## Configuration
The Admin dashboard is the sole source of integration settings. No account IDs, action labels, prices, currency or order IDs are hardcoded in runtime code. No command writes configuration; the previous v1.7.5 configuration writer is replaced by a non-writing retirement notice. Existing saved settings are not changed. In Admin > Configure > Analytics Pro, use the storefront channel, enable Analytics Pro, worldwide measurement, direct Google tag, journey delivery and standard Ads purchases, and save the actual GA4 ID, Ads ID and purchase label in their respective integration sections. COD counts on placement only if its existing Admin switch is enabled. Online payments must satisfy existing payment eligibility. Denied storage defaults, explicit opt-outs and no additional popup in worldwide mode remain unchanged. Use Google measurement only where permitted.

## Evidence from export (6)
61 GA4 messages, 3 tagged page groups (home, product, checkout), 14 GA4 hits. Ads destination is now detected and configured on all three page groups, but the separate Ads container is non-debuggable, with zero messages/hits. No order-success page, add_shipping_info, add_payment_info, purchase or dedicated conversion. Add-to-cart and begin-checkout each contain USD 18.30, quantity 1. CONVERSION_PENDING. This recording cannot establish whether an order was created or paid, or whether a post-placement delivery failed. It does not show a failed success-page dispatch. Enhanced Measurement form/scroll are still active; control those in Google rather than invent unsupported JavaScript settings.

## Code change
Bagisto's verified order and PayPal controllers flash order_id before responding to checkout placement. A subsequent background request may age flash data before the success controller sees it. This is a source-level failure path, not a proven explanation for this capture. Existing route observer now recognizes only successful order API responses that redirect to the exact success route, successful PayPal Smart Button capture responses, and PayPal Standard redirects to that success route. It requires freshly flashed order_id and matching channel before storing the short-lived, session-bound purchase context. No order IDs accepted from client inputs. Existing success snapshot/token, paid invoice/COD eligibility, HMAC transaction identity and per-destination acknowledgement remain intact. Newest context survives an older session write when the cache is available. A first-party opaque revision lets checkout poll discover a confirmed placement without navigating to success; state can recover context on a subsequent page. Analytics middleware retains only existing checkout order flash, not other flash values. This mitigates sequential flash consumption; it does not serialize every concurrent Laravel session write. If the order never exists or is ineligible, no purchase is created. A browser must still be able to load Google and execute dispatch; an ack is local queue evidence, not Google receipt. Cross-page retransmission remains possible before ack; transaction IDs remain stable. No checkout payment/controller response is altered by tracking, and no historic orders are replayed by install.

## Install
Back up existing files, extract into project root and run:

```sh
cd /opt/erosallure
docker compose exec -u www-data app php artisan optimize:clear
docker compose exec -u www-data app php artisan responsecache:clear
docker compose exec -u www-data app php artisan queue:restart
```
Purge CDN cache and restart long-lived PHP workers if relevant. No migration, Composer or NPM build. Do not run the retired v1.7.5 script. Check the browser status:

```js
console.table(window.AnalyticsProGoogleTag?.status());
```
Expect version 1.7.6, adsReason ready, adsConfigQueued true, commerceDelivery true in configured worldwide mode. For a fresh eligible order, purchaseContextAvailable should become true, and local GA4 and Ads dispatch counts should each be 1 (possibly on checkout before success). Tag Assistant must show actual purchase and dedicated conversion hits with matching dynamic values, currency, transaction ID and configured destination. If no purchase, verify the specific test order exists in Admin > Sales > Orders and check payment eligibility. The existing read-only v1.7.4 diagnostic can inspect the order without creating another one. Do not manually fire a conversion, replay orders or reset deduplication keys. Neither live database nor gateway nor actual Google ingestion was tested here.

## Offline tests
Run from the full repository root (the changed-file ZIP is not a standalone application):

```sh
php docs/analytics-pro-v1.7.6-smoke.php
node docs/analytics-pro-v1.7.6-browser-smoke.cjs
```
The PHP fixture doubles Laravel session, cache, database and cryptography; the Node VM simulates the browser adapter and network replies. The tests do not emulate the full Laravel middleware stack, a real gateway or Google tag runtime.
