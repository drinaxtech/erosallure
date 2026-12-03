/* Analytics Pro 1.7.9 — optional Google delivery of privacy-minimized storefront events. */
(function () {
    'use strict';
    const bootstrap = document.currentScript;
    if (!bootstrap || window.AnalyticsProGoogleTag) return;
    const {apGooglePage:page, apGooglePageKind:pageKind, apGoogleState:statePath, apGoogleConsent:consentPath, apGoogleJourney:journeyPath, apGooglePurchase:purchasePath} = bootstrap.dataset;
    let state = null, loaded = false, ready = false, busy = false, polling = false, timer, status = 'idle', delivered = 0, flushRequested = false;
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
    // Page groups are intentionally not product slugs or personal URLs. Campaign values are tightly bounded.
    const PAGE_GROUPS = Object.freeze({home:['/','Home'],contact:['/contact-us','Contact'],checkout:['/checkout/onepage','Checkout'],success:['/checkout/onepage/success','Order confirmation'],cart:['/checkout/cart','Cart'],search:['/search','Search'],product:['/_analytics/product','Product page'],category:['/_analytics/category','Category page'],catalog:['/_analytics/catalog','Catalog page'],other:['/_analytics/other','Other storefront page']});
    const SOURCES = new Set(['google','bing','yahoo','duckduckgo','facebook','instagram','tiktok','pinterest','reddit','youtube','newsletter','email','direct','test']);
    const MEDIUMS = new Set(['cpc','ppc','paid','paid_search','paid_social','social','organic','email','referral','display','affiliate','none','test']);
    function storageSignals(){
        const receipt=state?.storageControls && state?.storageConsent;
        const allowed=receipt && !privacySignal() && !state.optedOut;
        return {...DENIED,analytics_storage:allowed && receipt.analytics===true?'granted':'denied',ad_storage:allowed && state.adsStorageChoice===true && receipt.ads===true?'granted':'denied'};
    }
    function group(){
        if(page==='home'||page==='contact'||page==='checkout'||page==='success')return page;
        if(document.querySelector('[data-ap-view-product]'))return 'product';
        if(document.querySelector('[data-ap-category]'))return 'category';
        return ['cart','search','catalog'].includes(pageKind)?pageKind:'other';
    }
    function safeReferrer(){
        try{
            if(!document.referrer)return '';
            const u=new URL(document.referrer);
            if(!['https:','http:'].includes(u.protocol)||u.username||u.password)return '';
            if(u.origin===location.origin){
                const match=Object.values(PAGE_GROUPS).find(([path])=>!path.startsWith('/_analytics/')&&path===u.pathname);
                return location.origin+(match?match[0]:'/_analytics/other');
            }
            // Never forward arbitrary third-party domains, paths, search terms or query strings.
            const host=u.hostname.toLowerCase();
            if(/^(?:www\.)?(?:google\.(?:com|al|co\.uk|de|fr|it|ca|com\.au)|bing\.com|duckduckgo\.com|search\.yahoo\.com|facebook\.com|instagram\.com|t\.co|reddit\.com|pinterest\.com|youtube\.com)$/.test(host))return u.origin+'/';
        }catch(_){}
        return '';
    }
    function metadata(sourceGroup){
        if(!state.sitewide)return {};
        const current=group();const chosen=Object.prototype.hasOwnProperty.call(PAGE_GROUPS,sourceGroup)?sourceGroup:current;
        const [path,title]=PAGE_GROUPS[chosen];const url=new URL(path,location.origin);
        const live=new URL(location.href);const signals=storageSignals();
        if(chosen===current){
            // Coarse public channel labels are not visitor IDs. Retain only fixed values
            // for the existing cookieless measurement mode; finer campaign IDs require a choice.
            const source=live.searchParams.get('utm_source');const medium=live.searchParams.get('utm_medium');
            if(SOURCES.has(source))url.searchParams.set('utm_source',source);
            if(MEDIUMS.has(medium))url.searchParams.set('utm_medium',medium);
            if(signals.analytics_storage==='granted') for(const key of ['utm_id','utm_campaign']){const value=live.searchParams.get(key);if(/^\d{1,20}$/.test(value||''))url.searchParams.set(key,value);}
        }
        // Standard click attribution only following a separate explicit advertising storage choice.
        if(chosen===current && signals.ad_storage==='granted'){
            for(const key of ['gclid','gbraid','wbraid']){const value=live.searchParams.get(key);if(/^[A-Za-z0-9_-]{10,200}$/.test(value||''))url.searchParams.set(key,value);}
        }
        return {page_location:url.href,page_title:title,page_referrer:chosen===current?safeReferrer():''};
    }
    function applyStorage(update){
        const signals=storageSignals();
        gtag('set','restricted_data_processing',!(state.relaxRdpOnConsent===true && signals.ad_storage==='granted'));
        if(state.sitewide)gtag('set',metadata());
        if(update)gtag('consent','update',signals);
    }
    function emit(name,payload={},sourceGroup) {
        if (!active()) return false;
        if (state.directGoogle) gtag('event',name,{...payload,...metadata(sourceGroup),send_to:state.measurementId});
        else {
            window.dataLayer.push({ecommerce:null});
            window.dataLayer.push({event:name,analytics_pro:true,...metadata(sourceGroup),ecommerce:payload});
        }
        delivered++;
        return true;
    }
    function aggregatePayload(entry) {
        const qty=entry.quantity;
        if(!Number.isSafeInteger(qty) || qty<1 || qty>1000000) return {};
        const money=typeof entry.value==='number' && Number.isFinite(entry.value) && entry.value>=0 && /^[A-Z]{3}$/.test(entry.currency || '');
        const value=money?Number(entry.value.toFixed(2)):null;
        const source=Array.isArray(entry.lines)&&entry.lines.length>0&&entry.lines.length<=200 ? entry.lines : null;
        let items=[];
        if(source && source.every(l=>l && Number.isSafeInteger(l.quantity)&&l.quantity>0&&l.quantity<=1000000) && source.reduce((sum,l)=>sum+l.quantity,0)===qty){
            const priced=money && source.every(l=>typeof l.price==='number'&&Number.isFinite(l.price)&&l.price>=0&&l.price<=100000000) && source.reduce((sum,l)=>sum+Math.round(l.price*100)*l.quantity,0)===Math.round(value*100);
            items=source.map(l=>({item_id:'store_item',quantity:l.quantity,...(priced?{price:Number(l.price.toFixed(2))}:{})}));
        }else{
            // Compatibility with a previously queued aggregate or snapshot. Only one unit has a known price.
            items=[{item_id:'store_item',quantity:qty,...(money&&qty===1?{price:value}:{})}];
        }
        const payload={items};
        if(money){payload.value=value;payload.currency=entry.currency;}
        if(entry.name==='view_item_list'||entry.name==='select_item'){
            const list=entry.listKind==='category'?'Category':entry.listKind==='search'?'Search results':'Storefront list';
            payload.item_list_name=list;
            payload.items=items.map((l,index)=>({...l,index,item_list_name:list}));
        }
        if(entry.name==='add_shipping_info'&&entry.shippingTier==='Free shipping')payload.shipping_tier=entry.shippingTier;
        if(entry.name==='add_payment_info'&&['cashondelivery','paypal_smart_button','paypal_standard','moneytransfer'].includes(entry.paymentType))payload.payment_type=entry.paymentType;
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
                const {transaction_id,currency,value}=payload;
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
    // Called only after the actual cart action returns success. Never manufacture an event here.
    function flushJourney(){if(!active())return; if(polling){flushRequested=true;return;} schedule(0);}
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
                    if(!emit(entry.name,payload,entry.sourceGroup)) continue;
                    seen.add(entry.id);
                }
                ack.push(entry.id);
            }
            if(seen.size>1000) {for(const key of seen){if(!key.includes(':'))seen.delete(key);if(seen.size<=500)break;}}
        }catch(error){pollStatus='request-failed';lastHttpStatus=error?.httpStatus??null;/* retry the same acknowledgments; never interrupt checkout */}
        finally {polling=false;const flush=flushRequested;flushRequested=false;schedule(succeeded && flush ? 0 : (succeeded && ack.length ? 250 : (succeeded ? pollInterval() : 8000)));}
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
        if(state.sitewide)applyStorage(!!(state.storageControls && state.storageConsent));
        else gtag('set','restricted_data_processing',true);
        gtag('set','allow_ad_personalization_signals',false);
        gtag('set','allow_google_signals',false);
        gtag('set','ads_data_redaction',true);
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
    function storageControls(){
        if(!state?.sitewide || !state.storageControls || !state.mayLoad || state.optedOut || privacySignal() || document.getElementById('ap-google-storage'))return;
        const section=document.createElement('section');section.id='ap-google-storage';section.setAttribute('aria-label','Optional measurement cookies');
        section.style.cssText='max-width:960px;margin:12px auto;padding:12px;display:flex;gap:12px;flex-wrap:wrap;align-items:center;font:14px/1.5 system-ui,sans-serif';
        const text=document.createElement('span');text.textContent='Optional measurement cookies: Google Analytics and, if offered, Google Ads measurement. No personalized ads. Keep cookies denied or change your choices at any time.';section.append(text);
        const makeChoice=(title,checked)=>{const label=document.createElement('label');const input=document.createElement('input');input.type='checkbox';input.checked=checked;label.append(input,document.createTextNode(' '+title));section.append(label);return input;};
        const analytics=makeChoice('Allow analytics cookies',storageSignals().analytics_storage==='granted');
        const ads=state.adsStorageChoice===true?makeChoice('Allow advertising measurement cookies',storageSignals().ad_storage==='granted'):null;
        const message=document.createElement('span');message.setAttribute('role','status');message.textContent=state.storageConsent?'Preference saved':'Optional storage is denied by default';
        const save=document.createElement('button');save.type='button';save.textContent='Save choices';
        const deny=document.createElement('button');deny.type='button';deny.textContent='Keep cookies denied';
        for(const button of [save,deny]){button.style.cssText='border:1px solid currentColor;border-radius:5px;padding:6px 12px;background:transparent;cursor:pointer';section.append(button);}
        async function choose(allowAnalytics,allowAds){
            if(busy||leaving||privacySignal())return;
            busy=true;save.disabled=deny.disabled=true;
            // Apply any withdrawal immediately. Never grant storage until the server confirms the explicit choice.
            const prior=storageSignals();
            if((!allowAnalytics&&prior.analytics_storage==='granted')||(!allowAds&&prior.ad_storage==='granted')){
                state.storageConsent={analytics:allowAnalytics&&prior.analytics_storage==='granted',ads:allowAds&&prior.ad_storage==='granted'};
                if(loaded)applyStorage(true);
            }
            try{
                const result=await post(consentPath,{storage_preferences:true,analytics:allowAnalytics,ads:allowAds});
                if(leaving)return;
                if(typeof result?.storageConsent?.analytics!=='boolean'||typeof result?.storageConsent?.ads!=='boolean')throw new Error('Invalid preference');
                state.storageConsent=result.storageConsent;
                if(loaded)applyStorage(true);else start();
                analytics.checked=storageSignals().analytics_storage==='granted';if(ads)ads.checked=storageSignals().ad_storage==='granted';
                message.textContent='Preference saved';
            }catch(_){message.textContent='Preference could not be saved. Please retry before leaving this page.';}
            finally{busy=false;save.disabled=deny.disabled=false;}
        }
        save.addEventListener('click',()=>choose(analytics.checked,ads?.checked===true));
        deny.addEventListener('click',()=>{analytics.checked=false;if(ads)ads.checked=false;return choose(false,false);});
        section.append(message);(document.querySelector('footer')||document.body).append(section);
    }
    function controls() {
        if(state?.sitewide){try{storageControls();}catch(_){/* Optional UI must not interrupt measurement. */}return;}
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
    window.AnalyticsProGoogleTag=Object.freeze({flushJourney,status:()=>({status,configured:state?.configured===true,enabled:state?.enabled===true,eligible:state?.eligible===true,consent:state?.consent??null,sitewide:state?.sitewide===true,worldwide:state?.worldwide===true,mode:state?.mode??null,reason:state?.reason??null,mayLoad:state?.mayLoad===true,regionUS:state?.regionUS===true,optedOut:state?.optedOut===true,storageMode:state?.sitewide?(state.storageControls?'explicit-choice':'denied-defaults'):'legacy-opt-in',storageConsent:state?.sitewide?storageSignals():null,pageGroup:state?.sitewide?group():null,commerceDelivery:state?.commerceDelivery===true,directGoogle:state?.directGoogle===true,journeyEnabled:state?.journeyEnabled===true,queuedEvents:delivered,loaded:ready,pollStatus,lastHttpStatus,purchaseReason,successContextPresent:!!successContext,purchaseContextAvailable:state?.purchaseContextAvailable===true,page,initialPurchaseReason,purchasePollStatus,purchaseHttpStatus,purchaseDispatchCount,version:'1.7.9',serverVersion:state?.adapterVersion??null,bootstrapVersion:bootstrap.dataset.apGoogleVersion??null,versionMatch:state?.adapterVersion==='1.7.9' && bootstrap.dataset.apGoogleVersion==='1.7.9',deliveryProtection,purchaseRetryAfter,leaving,adsReason:state?.adsReason??null,adsScope:state?.adsScope??null,adsSwitchEnabled:state?.adsSwitchEnabled??null,adsIdValid:state?.adsIdValid??null,adsLabelValid:state?.adsLabelValid??null,adsConfigQueued,adsDispatchCount,ga4PurchaseDispatchCount})});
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
