/* Local synthetic GTM diagnostics; not a storefront script. */
(function () {
    'use strict';
    const byId = id => document.getElementById(id);
    const names = ['view_item','view_item_list','select_item','add_to_cart','remove_from_cart',
        'view_cart','begin_checkout','add_shipping_info','add_payment_info','purchase','refund','search','add_to_wishlist'];
    const safeOrigin = ['127.0.0.1','localhost','[::1]'].includes(location.hostname)
        && ['http:','https:'].includes(location.protocol);
    const validId = id => /^GTM-[A-Z0-9]{3,32}$/.test(id);
    let loaded = false, transaction = 'AP-TEST-' + Date.now();
    for (const name of names) {
        const option = document.createElement('option');
        option.value = name; option.textContent = name; byId('event').append(option);
    }
    if (!safeOrigin) {
        byId('status').textContent = 'Blocked: laboratory must run on a loopback origin.';
        byId('load').disabled = true;
        byId('emit').disabled = true;
        return;
    }
    window.dataLayer = window.dataLayer || [];
    const gtag = function () { window.dataLayer.push(arguments); };
    gtag('consent','default',{analytics_storage:'denied',ad_storage:'denied',
        ad_user_data:'denied',ad_personalization:'denied'});
    byId('load').addEventListener('click', () => {
        const id = byId('container').value.trim();
        if (loaded || !byId('confirm').checked || !validId(id)) {
            byId('status').textContent = 'Enter a valid test GTM ID and confirm the test container.';
            return;
        }
        // Never replay synthetic preview events into a newly loaded container.
        if (window.dataLayer.some(item => item && typeof item.event === 'string')) {
            byId('status').textContent = 'Reset the lab before loading GTM to prevent replay.';
            return;
        }
        loaded = true;
        byId('load').disabled = true;
        byId('container').disabled = true;
        gtag('consent','update',{analytics_storage:'granted',ad_storage:'denied',
            ad_user_data:'denied',ad_personalization:'denied'});
        window.dataLayer.push({'gtm.start':Date.now(),event:'gtm.js'});
        const script = document.createElement('script');
        script.async = true; script.referrerPolicy = 'no-referrer';
        script.src = 'https://www.googletagmanager.com/gtm.js?id=' + encodeURIComponent(id);
        script.onload = () => { byId('status').textContent = 'GTM script loaded. Check Network and your separate test property; tag delivery is not confirmed by this status.'; };
        script.onerror = () => { byId('status').textContent = 'Script load failed. Check connection, blockers and container ID; reset before retrying.'; };
        document.head.appendChild(script);
    });
    byId('emit').addEventListener('click', () => {
        const event = byId('event').value;
        if (!names.includes(event)) return;
        const ecommerce = {currency:'USD',value:19.95,items:[{item_id:'AP-TEST-SKU',item_name:'Synthetic travel accessory',price:19.95,quantity:1}]};
        if (['view_item_list','select_item'].includes(event)) ecommerce.item_list_id='synthetic-list';
        if (['purchase','refund'].includes(event)) ecommerce.transaction_id=transaction;
        if (event==='purchase') {ecommerce.tax=0; ecommerce.shipping=0;}
        if (event==='add_shipping_info') ecommerce.shipping_tier='synthetic-standard';
        if (event==='add_payment_info') ecommerce.payment_type='synthetic';
        const id = crypto.randomUUID();
        const payload = {event,event_id:id,ap_test:true};
        if (event==='search') payload.search_term='synthetic test search'; else payload.ecommerce=ecommerce;
        window.dataLayer.push({ecommerce:null});
        window.dataLayer.push(payload);
        byId('output').textContent=JSON.stringify(payload,null,2);
    });
    byId('reset').addEventListener('click',()=>location.reload());
})();
