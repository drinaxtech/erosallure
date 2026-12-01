/* Analytics Pro 1.7.7 — optional Google delivery of privacy-minimized storefront events. */
(function () {
    'use strict';
    const bootstrap = document.currentScript;
    if (!bootstrap || window.AnalyticsProGoogleTag) return;
    const {apGooglePage:page, apGoogleState:statePath, apGoogleConsent:consentPath, apGoogleJourney:journeyPath, apGooglePurchase:purchasePath} = bootstrap.dataset;
    let state = null, loaded = false, ready = false, busy = false, polling = false, timer, status = 'idle', delivered = 0;
    const seen = new Set();
    let leaving=false, deliveryOwner=null, deliveryProtection=null, purchaseRetryAfter=null, serverClockOffset=0;
    let successContext = null, successSnapshot = null, purchaseTimer, purchasePolling=false, purchasePollStatus="not-started", purchaseHttpStatus=null, initialPurchaseReason=null, purchaseDispatchCount=0, purchaseBlocked=false, adsConfigQueued=false, adsDispatchCount=0, ga4PurchaseDispatchCount=0;
    // Consume the same-origin success token before loading Google; never put it in the data layer.
    function readSuccessContext(){
        const marker=document.querySelector('[data-ap-google-success-context]');
        if (marker && typeof marker.dataset?.apGoogleSuccessContext==='string') {successContext=marker.dataset.apGoogleSuccessContext;marker.remove();}
        const snapshot=document.querySelector('[data-ap-google-purchase-snapshot]');
        if(snapshot){
            try {
                successSnapshot=JSON.parse(snapshot.dataset.apGooglePurchaseSnapshot);
                if(typeof successSnapshot.context==='string') successContext=successSnapshot.context;
                initialPurchaseReason=successSnapshot.reason || 'unknown';
            } catch (_) { initialPurchaseReason='invalid-success-snapshot'; }
            finally {snapshot.remove();}
        }
    }
    const pollInterval=()=>['checkout','success'].includes(page) && purchaseReason!=='already-dispatched' ? 2000 : 8000;
    const contextBody=()=>successContext?{success_context:successContext}:{};
    const deliveryBody=()=>({...contextBody(),delivery_page:page,...(deliveryOwner?{delivery_owner:deliveryOwner}:{})});
    function readDelivery(result){
        if (/^[a-f0-9]{32}$/.test(result?.deliveryOwner || '')) deliveryOwner=result.deliveryOwner;
        deliveryProtection=result?.deliveryProtection || deliveryProtection;
        purchaseRetryAfter=Number.isFinite(result?.retryAfterMs)?Math.max(250,Math.min(12000,result.retryAfterMs)):null;
    }
    function currentLease(result){return !Number.isFinite(result?.deliveryExpiresAt) || Date.now()+serverClockOffset<result.deliveryExpiresAt-1000;}
    let ack = [], purchaseAck = null, purchaseReason = 'not-checked', pollStatus = 'not-started',lastHttpStatus=null;
    const DENIED = {analytics_storage:'denied',ad_storage:'denied',ad_user_data:'denied',ad_personalization:'denied'};
    const GRANTED = {...DENIED,analytics_storage:'granted'};
    const EVENTS = new Set(['view_item','view_item_list','select_item','add_to_cart','remove_from_cart','view_cart','begin_checkout','add_shipping_info','add_payment_info','search','add_to_wishlist']);
    const endpoint = path => {
        if (!path) throw new Error('Missing endpoint');
        const url = new URL(path, location.origin);
        if (url.origin !== location.origin) throw new Error('Invalid endpoint');
        return url;
    };
    function approvedContext(pages) {
        if (!pages || typeof pages[page] !== 'string') return false;
        const approved = Object.values(pages).map(path => endpoint(path).href);
        return approved.includes(location.href) && location.href === endpoint(pages[page]).href && (!document.referrer || approved.includes(document.referrer));
    }
    function privacySignal() {return navigator.globalPrivacyControl === true || navigator.doNotTrack === '1' || window.doNotTrack === '1';}
    async function getState() {
        const url=endpoint(statePath); url.searchParams.set('page',page);
        const r=await fetch(url,{credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json'}});
        if(!r.ok) throw new Error('Google state unavailable');
        state=await r.json();
        if(Number.isFinite(state.serverTimeMs)) serverClockOffset=state.serverTimeMs-Date.now();
        return state;
    }
    async function post(path,body) {
        const r=await fetch(endpoint(path),{method:'POST',credentials:'same-origin',cache:'no-store',keepalive:true,headers:{'Content-Type':'application/json',Accept:'application/json','X-CSRF-TOKEN':state.csrf},body:JSON.stringify(body)});
        if(!r.ok) {const error=new Error('Google endpoint unavailable');error.httpStatus=r.status;throw error;}
        return r.json();
    }
    function gtag(){window.dataLayer.push(arguments);}
    function active(){return !leaving && ready && state?.journeyEnabled === true && state?.mayLoad === true && !state.optedOut && !privacySignal();}
    function metadata(){return state.sitewide ? {page_location:location.origin+'/',page_title:'Storefront',page_referrer:''} : {};}
    function emit(name,payload={}) {
        if (!active()) return false;
        if (state.directGoogle) gtag('event',name,{...payload,...metadata(),send_to:state.measurementId});
        else {
            window.dataLayer.push({ecommerce:null});
            window.dataLayer.push({event:name,analytics_pro:true,...metadata(),ecommerce:payload});
        }
        delivered++;
        return true;
    }
    function aggregatePayload(entry) {
        const qty=entry.quantity;
        if(!Number.isSafeInteger(qty) || qty<1 || qty>1000000) return {};
        const item={item_id:'store_item',quantity:qty};
        const payload={items:[item]};
        if(typeof entry.value==='number' && Number.isFinite(entry.value) && entry.value>=0 && /^[A-Z]{3}$/.test(entry.currency || '')) {
            payload.value=entry.value; payload.currency=entry.currency;
            item.price=Number((entry.value/qty).toFixed(8));
        }
        return payload;
    }
    function purchaseEvent(p) {
        if (!active() || !p || !/^[a-f0-9]{64}$/.test(p.transaction_id || '') || !/^[A-Z]{3}$/.test(p.currency || '') || typeof p.value !== 'number' || !Number.isFinite(p.value) || p.value<0) return;
        const destinations=[];
        // Generic item is deliberately not a real product or SKU. Item-level catalog data stays first-party.
        const aggregate=aggregatePayload(p);
        if(!aggregate.items || typeof p.ads_value!=='number' || !Number.isFinite(p.ads_value) || p.ads_value<0 || typeof p.tax!=='number' || !Number.isFinite(p.tax) || p.tax<0 || typeof p.shipping!=='number' || !Number.isFinite(p.shipping) || p.shipping<0) return;
        const payload={transaction_id:p.transaction_id,...aggregate,tax:p.tax,shipping:p.shipping};
        for(const destination of ['ga4','ads']) {
            if (p[destination] !== true) continue;
            const key=p.transaction_id+':'+destination;
            if (seen.has(key)){destinations.push(destination);continue;}
            if (destination==='ga4') {
                if(!emit('purchase',payload)) continue;
                ga4PurchaseDispatchCount++;
            } else {
                if (!active() || (state.directGoogle && !adsConfigQueued) || !/^AW-[0-9]+$/.test(state.adsId || '') || !/^[A-Za-z0-9_-]{1,128}$/.test(state.adsLabel || '')) continue;
                const {transaction_id,currency}=payload; const value=p.ads_value;
                if(state.directGoogle) gtag('event','conversion',{send_to:state.adsId+'/'+state.adsLabel,transaction_id,currency,value,...metadata()});
                else window.dataLayer.push({event:'analytics_pro_ads_purchase',analytics_pro:true,transaction_id,currency,value,...metadata()});
                adsDispatchCount++;
            }
            seen.add(key); destinations.push(destination);purchaseDispatchCount++;
        }
        if(destinations.length) purchaseAck={purchase_transaction:p.transaction_id,destinations};
    }
    function shouldCheckPurchase(){return active() && !purchaseBlocked && !!purchasePath && (page==='success' || !!successContext || state.purchaseContextAvailable===true);}
    function schedulePurchase(delay=2000){clearTimeout(purchaseTimer);if(shouldCheckPurchase())purchaseTimer=setTimeout(checkPurchase,delay);}
    async function checkPurchase(){
        if(purchasePolling || !shouldCheckPurchase())return;
        if(document.visibilityState==='hidden'){schedulePurchase(8000);return;}
        purchasePolling=true;
        let success=false;
        try {
            const sent=purchaseAck;
            const result=await post(purchasePath,{...(sent||{}),...deliveryBody()});
            purchasePollStatus='ok';purchaseHttpStatus=null;purchaseReason=result.purchaseReason||'unknown';
            readDelivery(result);
            if(result.allowed!==true){purchaseBlocked=true;return;}
            if(sent===purchaseAck)purchaseAck=null;
            if(!active())return;
            // Do not emit from a document that is navigating away or from an expired reservation.
            if(document.visibilityState==='visible' && currentLease(result)) purchaseEvent(result.purchase);
            success=true;
        }catch(error){purchasePollStatus='request-failed';purchaseHttpStatus=error?.httpStatus??null;}
        finally {
            purchasePolling=false;
            if(purchaseAck || purchaseReason!=='already-dispatched')schedulePurchase(success?(purchaseAck?0:(purchaseRetryAfter??2000)):8000);
        }
    }
    function schedule(delay=pollInterval()) {clearTimeout(timer);if(active())timer=setTimeout(poll,delay);}
    async function poll() {
        if(polling || !active()) return;
        if(document.visibilityState==='hidden'){schedule();return;}
        polling=true;
        let succeeded=false;
        try {
            const body={ack:[...ack],behavior_only:true,...(page==='checkout'?{check_purchase_context:true}:{})};
            const result=await post(journeyPath,body);
            if(result.allowed!==true){state.journeyEnabled=false;return;}
            ack=[]; succeeded=true; pollStatus='ok';lastHttpStatus=null;
            // A completed placement may be confirmed before the success navigation occurs.
            const revision=result.purchaseContextRevision;
            if(page==='checkout' && typeof revision==='string' && /^[a-f0-9]{64}$/.test(revision) && revision!==state.purchaseContextRevision){
                state.purchaseContextRevision=revision;state.purchaseContextAvailable=true;
                purchaseReason='not-checked';purchaseBlocked=false;schedulePurchase(0);
            }
            if(!active()) return;
            for(const entry of (Array.isArray(result.events)?result.events:[]).slice(0,100)) {
                if(!entry || !/^[a-f0-9-]{36}$/i.test(entry.id || '') || !EVENTS.has(entry.name)) continue;
                if(!seen.has(entry.id)) {
                    const payload=entry.name==='search'?{}:aggregatePayload(entry);
                    if(!payload.items && entry.name!=='search' && entry.name!=='view_cart') {ack.push(entry.id);continue;}
                    if(!emit(entry.name,payload)) continue;
                    seen.add(entry.id);
                }
                ack.push(entry.id);
            }
            if(seen.size>1000) {for(const key of seen){if(!key.includes(':'))seen.delete(key);if(seen.size<=500)break;}}
        }catch(error){pollStatus='request-failed';lastHttpStatus=error?.httpStatus??null;/* retry the same acknowledgments; never interrupt checkout */}
        finally {polling=false;schedule(succeeded && ack.length ? 250 : (succeeded ? pollInterval() : 8000));}
    }
    function start() {
        if(loaded) return;
        if(!state?.enabled){status='disabled';return;}
        if(state.optedOut || privacySignal()){status='browser-or-saved-opt-out';return;}
        if(state.sitewide && !state.worldwide && !state.regionUS){status='us-region-unverified';return;}
        if(!state.eligible){status='not-approved';return;}
        if(!state.sitewide && !approvedContext(state.pages)){status='url-or-referrer-not-approved';return;}
        if(!state.sitewide && state.consent !== true){status='consent-required';return;}
        if(state.mayLoad !== true){status='not-authorized';return;}
        const direct=state.sitewide && state.directGoogle === true;
        const id=direct?state.measurementId:state.container;
        if(!(direct?/^G-[A-Z0-9]{1,32}$/:/^GTM-[A-Z0-9]{1,32}$/).test(id || '')){status='invalid-container';return;}
        if(window.google_tag_manager || document.querySelector('script[src*="googletagmanager.com/"]') || (window.dataLayer!==undefined && (!Array.isArray(window.dataLayer) || window.dataLayer.length))){status='conflicting-tag';return;}
        window.dataLayer=window.dataLayer || [];
        gtag('consent','default',DENIED);
        if(!state.sitewide)gtag('consent','update',GRANTED);
        gtag('set','restricted_data_processing',true);
        gtag('set','allow_ad_personalization_signals',false);
        gtag('set','allow_google_signals',false);
        gtag('set','ads_data_redaction',true);
        if(state.sitewide)gtag('set',metadata());
        if(direct){
            gtag('set','send_page_view',false);
            gtag('js',new Date());
            gtag('config',id,{send_page_view:false,allow_google_signals:false,allow_ad_personalization_signals:false,...metadata()});
            if(/^AW-[0-9]+$/.test(state.adsId || '')) {
                gtag('config',state.adsId,{send_page_view:false,allow_ad_personalization_signals:false,...metadata()});
                adsConfigQueued=true;
            }
        }else window.dataLayer.push({'gtm.start':Date.now(),event:'gtm.js'});
        const tag=document.createElement('script');tag.async=true;tag.referrerPolicy='no-referrer';
        tag.src='https://www.googletagmanager.com/'+(direct?'gtag/js?id=':'gtm.js?id=')+encodeURIComponent(id);
        loaded=true;status='loading';
        tag.onload=()=>{
            if(leaving)return;
            if(privacySignal() || state.optedOut){status='browser-or-saved-opt-out';return;}
            status='loaded';ready=true;
            if(direct)gtag('event','page_view',{...metadata(),send_to:id});
            else {window.dataLayer.push({ecommerce:null});window.dataLayer.push({event:'page_view',analytics_pro:true,...metadata()});}
            if(active()){
                // Dispatch a server-confirmed snapshot immediately; independent endpoint then acknowledges/retries.
                if(successSnapshot && page==='success'){
                    purchaseReason=initialPurchaseReason;
                    readDelivery(successSnapshot);
                    if(currentLease(successSnapshot)) purchaseEvent(successSnapshot.purchase);
                    successSnapshot=null;
                }
                if(shouldCheckPurchase())checkPurchase();
                poll();
            }
        };
        tag.onerror=()=>{status='load-failed';ready=false;};
        document.head.appendChild(tag);
    }
    function controls() {
        if(state?.sitewide || !state?.eligible || !approvedContext(state.pages) || document.getElementById('ap-google-privacy')) return;
        const section=document.createElement('section');section.id='ap-google-privacy';
        section.style.cssText='max-width:960px;margin:12px auto;padding:12px;display:flex;gap:8px;flex-wrap:wrap;align-items:center;justify-content:center;font:14px/1.5 system-ui,sans-serif';
        section.setAttribute('aria-label','Optional Google Analytics');
        const label=document.createElement('span');label.textContent='Optional Google Analytics on reviewed public pages (not advertising or product tracking).';section.append(label);
        const message=document.createElement('span');message.setAttribute('role','status');
        const buttons=[];
        for(const [title,choice] of [['Allow Google Analytics',true],['Reject / withdraw Google Analytics',false]]){
            const button=document.createElement('button');button.type='button';button.textContent=title;
            button.style.cssText='border:1px solid currentColor;border-radius:5px;padding:6px 12px;background:transparent;cursor:pointer';
            buttons.push(button);section.append(button);
            button.addEventListener('click',async()=>{
                if(busy || (choice && privacySignal()))return;
                busy=true;buttons.forEach(b=>b.disabled=true);
                if(!choice && loaded)gtag('consent','update',DENIED);
                try{await post(consentPath,{analytics:choice,page});await getState();if(!choice && loaded){location.reload();return;}if(choice)start();message.textContent=state.consent===true?'Allowed':'Not allowed';}
                catch(_){message.textContent='Preference could not be confirmed; reload and retry.';}
                finally{busy=false;buttons.forEach(b=>b.disabled=false);}
            });
        }
        message.textContent=privacySignal()?'Browser privacy preference: disabled':state.consent===true?'Allowed':'Not allowed';
        section.append(message);(document.querySelector('footer')||document.body).append(section);
    }
    async function init(){try{readSuccessContext();await getState();controls();start();}catch(_){status='state-unavailable';}}
    window.AnalyticsProGoogleTag=Object.freeze({status:()=>({status,configured:state?.configured===true,enabled:state?.enabled===true,eligible:state?.eligible===true,consent:state?.consent??null,sitewide:state?.sitewide===true,worldwide:state?.worldwide===true,mode:state?.mode??null,reason:state?.reason??null,mayLoad:state?.mayLoad===true,regionUS:state?.regionUS===true,optedOut:state?.optedOut===true,storageMode:state?.sitewide?'denied-defaults':'legacy-opt-in',commerceDelivery:state?.commerceDelivery===true,directGoogle:state?.directGoogle===true,journeyEnabled:state?.journeyEnabled===true,queuedEvents:delivered,loaded:ready,pollStatus,lastHttpStatus,purchaseReason,successContextPresent:!!successContext,purchaseContextAvailable:state?.purchaseContextAvailable===true,page,initialPurchaseReason,purchasePollStatus,purchaseHttpStatus,purchaseDispatchCount,version:'1.7.7',deliveryProtection,purchaseRetryAfter,leaving,adsReason:state?.adsReason??null,adsScope:state?.adsScope??null,adsSwitchEnabled:state?.adsSwitchEnabled??null,adsIdValid:state?.adsIdValid??null,adsLabelValid:state?.adsLabelValid??null,adsConfigQueued,adsDispatchCount,ga4PurchaseDispatchCount})});
    if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init,{once:true});else init();
    document.addEventListener('visibilitychange',()=>{if(document.visibilityState==='visible' && active()){schedule(0);if(shouldCheckPurchase() && purchaseReason!=='already-dispatched')schedulePurchase(0);}});
    window.addEventListener('pagehide',()=>{
        const wasActive=active();
        leaving=true;clearTimeout(timer);clearTimeout(purchaseTimer);
        if(wasActive && ack.length)post(journeyPath,{ack:[...ack],behavior_only:true}).catch(()=>{});
        if(wasActive && purchaseAck && purchasePath)post(purchasePath,{...purchaseAck,...deliveryBody(),ack_only:true}).catch(()=>{});
    });
    window.addEventListener('pageshow',e=>{if(e.persisted){if(loaded)location.reload();else {leaving=false;if(state)start();}}});
})();
