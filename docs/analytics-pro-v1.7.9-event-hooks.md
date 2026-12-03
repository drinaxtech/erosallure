# v1.7.9: actual hook map

The existing deferred Blade bootstrap is the sole source of the Google adapter. Do not paste a second gtag snippet into your head. The complete replacement implementation is `public/analytics-pro/google-tag-v1.7.9.js` (identical to the stable `google-tag.js` path). Below are excerpts of the real hooks, not a separate installation. IDs and label come from `GoogleTagController::state()` using `GoogleTagPolicy::configuration()` and Admin configuration. Direct mode uses only gtag.js; pre-existing GTM mode remains available if the merchant has it selected.

## Initialization (inside `start()`, in direct mode)

```js
window.dataLayer=window.dataLayer || [];
gtag('consent','default',DENIED);
if(!state.sitewide)gtag('consent','update',GRANTED);
if(state.sitewide)applyStorage(!!(state.storageControls && state.storageConsent));
else gtag('set','restricted_data_processing',true);
gtag('set','allow_ad_personalization_signals',false);
gtag('set','allow_google_signals',false);
gtag('set','ads_data_redaction',true);
gtag('set','send_page_view',false);
gtag('js',new Date());
gtag('config',id,{send_page_view:false,allow_google_signals:false,allow_ad_personalization_signals:false,...metadata()});
if(/^AW-[0-9]+$/.test(state.adsId || '')) {
    gtag('config',state.adsId,{send_page_view:false,allow_ad_personalization_signals:false,...metadata()});
    adsConfigQueued=true;
}
```

`DENIED`, `GRANTED`, `applyStorage`, `metadata`, `id` and the existing `gtag` function are defined within that same adapter; the loader is appended once and the manual page view is emitted on successful load. Actual preferences, not a fabricated blanket grant, control storage. Personalization and ad_user_data remain denied. The new physical filename and version handshake prevent silent reliance on the old metadata implementation. Raw URLs/search terms are not exported.

## Reusable items builder

See `GoogleJourney::aggregate()` and `GoogleJourney::lines()` (complete PHP implementations in the package) and `aggregatePayload(entry)` in the adapter. Cart items come from `Commerce::snapshot()` and `Commerce::item()`, order items from `GooglePurchase::inspectOrder()`. This is the actual server builder call for a saved order:

```php
$lines = GoogleJourney::lines($items,['quantity'=>$quantity,'currency'=>$currency,'value'=>$merchandise]);
```

`$items` contains `quantity` and, where available, the actual net order unit amount from `qty_ordered`, `price` and `discount_amount`. The browser serializer maps every validated source line to a generic item with quantity and a verified two-decimal price, or omits the price if reconciliation fails. It never forwards a sensitive catalog ID/name/category or fabricates the average. First-party reports retain real product identity.

## view_item_list

`public/analytics-pro/analytics-v1.3.1.js`, `scan()`. Existing card markers determine the real list entries. Source index is relative to each emitted batch. The server validates IDs and preserves their counts; the external payload is anonymous.

```js
for (let i=0;i<fresh.length;i+=100) track('view_item_list',fresh.slice(i,i+100),kind);
```

## select_item

Same first-party adapter, `onClick(e)` after matching the actual card marker to the selected link. For one simple product the server resolves the final display price.

```js
if (marker) track('select_item',[Number(marker.dataset.apCard)]);
```

## view_item

Same first-party adapter, `start()` using the real product marker rendered by the Blade view. Simple products use the actual type API. Configurable product views without the selected variant don't get an invented price.

```js
const product=document.querySelector('[data-ap-view-product]');
if (product) track('view_item',[Number(product.dataset.apViewProduct)]);
```

## add_to_cart

`app/AnalyticsPro/Services/Commerce.php`, `afterAdd($cart)` called by the successful cart mutation hook. Existing code is retained:

```php
[$added]=self::delta($this->before,$this->snapshot($cart));
$this->cartEvent('add_to_cart',$added,$cart);
```

The included two-template patch adds `try { window.AnalyticsProGoogleTag?.flushJourney?.(); } catch (_) {}` immediately after the real API success branch updates the mini cart. It requests delivery; it does not create a second event or block the redirect. A Buy Now handoff can still deliver on the next page with the safe originating page group.

## begin_checkout

`app/AnalyticsPro/Http/CheckoutObservation.php`, successful checkout HTML response; 30-minute per-cart-snapshot guard in `GoogleJourney`:

```php
$snapshot = app(Commerce::class)->snapshot($cart);
ksort($snapshot,SORT_NUMERIC);
$items = array_values($snapshot);
$checkoutKey = (string)$cart->id.'|'.hash('sha256',json_encode($snapshot,JSON_THROW_ON_ERROR));
app(GoogleJourney::class)->enqueue('begin_checkout', $items, $cart->cart_currency_code, Commerce::value($items), [], $checkoutKey);
```

## add_shipping_info

`CheckoutObservation::steps()` only after validated shipping selection; `Commerce::checkoutStep()` passes the actual selected method through the existing Recorder. GoogleJourney limits it to known free shipping label, no address.

```php
if ($name === 'add_shipping_info' && ($context['shipping_tier'] ?? null) === 'free_free') $aggregate['shippingTier'] = 'Free shipping';
```

## add_payment_info

`CheckoutObservation::steps()` only after payment selection/automatic review. Recorder uses the existing payment method code, filtered by GoogleJourney:

```php
if ($name === 'add_payment_info' && in_array($context['payment_type'] ?? null,['cashondelivery','paypal_smart_button','paypal_standard','moneytransfer'],true)) $aggregate['paymentType'] = $context['payment_type'];
```

## purchase and conversion

`GooglePurchase::prepareSuccess()` called by actual order-success controller and independent endpoint recovery; existing `purchaseEvent()` iterates server-authorized destinations with the lease/ack protection. Value is common net merchandise. The opaque transaction ID is unchanged from earlier releases; do not replace it with an order number and break historical deduplication.

```js
if(!emit('purchase',payload)) continue;
// In the independently guarded Ads branch:
const {transaction_id,currency,value}=payload;
if(state.directGoogle) gtag('event','conversion',{send_to:state.adsId+'/'+state.adsLabel,transaction_id,currency,value,...metadata()});
```

`emit` uses the configured GA4 destination and safe metadata. These excerpts belong to the existing separate destination branches, not a second pair of events.

## search

`analytics-v1.3.1.js`, `start()` on the actual search page. Search event counts remain available without forwarding customer free-text query (which may reveal sensitive interests or personal data).

```js
if (endpoints.apPage==='search') track('search');
```

All non-purchase events continue through the existing server `Recorder`/`GoogleJourney` buffer, then browser `emit(name,payload,sourceGroup)` with dynamic destination. No invented cart/order structure, fake purchase, extra loader or new Google conversion action.
