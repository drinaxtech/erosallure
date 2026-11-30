/* Analytics Pro 1.6.0 — worldwide, US sitewide or legacy GTM measurement; separate from first-party analytics. */
(function () {
    'use strict';
    const bootstrap = document.currentScript;
    if (!bootstrap || window.AnalyticsProGoogleTag) return;
    const {apGooglePage:page, apGoogleState:statePath, apGoogleConsent:consentPath} = bootstrap.dataset;
    let state = null, loaded = false, busy = false, status = 'idle';
    const DENIED = {analytics_storage:'denied',ad_storage:'denied',ad_user_data:'denied',ad_personalization:'denied'};
    const GRANTED = {...DENIED,analytics_storage:'granted'};
    const endpoint = path => {
        const url = new URL(path, location.origin);
        if (url.origin !== location.origin) throw new Error('Invalid endpoint');
        return url;
    };
    function approvedContext(pages) {
        const approved = Object.values(pages || {}).map(path => endpoint(path).href);
        // Don't hand query strings, fragments or previous sensitive page URLs to external scripts.
        if (!approved.includes(location.href) || location.href !== endpoint(pages[page]).href) return false;
        return !document.referrer || approved.includes(document.referrer);
    }
    function privacySignal() {return navigator.globalPrivacyControl === true || navigator.doNotTrack === '1' || window.doNotTrack === '1';}
    async function getState() {
        const url=endpoint(statePath); url.searchParams.set('page',page);
        const r=await fetch(url,{credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json'}});
        if(!r.ok) throw new Error('GTM state unavailable');
        state=await r.json(); return state;
    }
    async function saveConsent(choice) {
        const r=await fetch(endpoint(consentPath),{method:'POST',credentials:'same-origin',cache:'no-store',headers:{'Content-Type':'application/json',Accept:'application/json','X-CSRF-TOKEN':state.csrf},body:JSON.stringify({analytics:choice,page})});
        if(!r.ok) throw new Error('Preference not saved');
        return r.json();
    }
    function gtag(){window.dataLayer.push(arguments);}
    function start() {
        if(loaded) return;
        if(!state?.enabled){status='disabled';return;}
        if(state.optedOut || privacySignal()){status='browser-or-saved-opt-out';return;}
        if(state.sitewide && !state.worldwide && !state.regionUS){status='us-region-unverified';return;}
        if(!state.eligible){status='not-approved';return;}
        if(!state.sitewide && !approvedContext(state.pages)){status='url-or-referrer-not-approved';return;}
        if(!state.sitewide && state.consent !== true){status='consent-required';return;}
        if(state.mayLoad !== true){status='not-authorized';return;}
        if(!/^GTM-[A-Z0-9]{1,32}$/.test(state.container || '')) {status='invalid-container';return;}
        // Don't mix with an existing container or queued data (which might contain sensitive data).
        if(window.google_tag_manager || document.querySelector('script[src*="googletagmanager.com/"]') ||
            (window.dataLayer !== undefined && (!Array.isArray(window.dataLayer) || window.dataLayer.length))) {
            status='conflicting-tag'; return;
        }
        window.dataLayer=window.dataLayer || [];
        gtag('consent','default',DENIED);
        // Automatic modes use denied storage defaults (cookieless measurement), not a fabricated opt-in.
        // Keep all advertising personalization off; the published GTM container must honor these settings.
        if (!state.sitewide) gtag('consent','update',GRANTED);
        gtag('set','restricted_data_processing',true);
        gtag('set','allow_ad_personalization_signals',false);
        gtag('set','allow_google_signals',false);
        gtag('set','ads_data_redaction',true);
        // Supply non-sensitive generic page metadata before container initialization.
        // The published container must also disable enhanced measurement and use these values.
        const pageContext = state.sitewide ? {page_location:location.origin+'/',page_title:'Storefront',page_referrer:''} : {};
        if (state.sitewide) gtag('set',pageContext);
        window.dataLayer.push({'gtm.start':Date.now(),event:'gtm.js'});
        const tag=document.createElement('script');
        tag.async=true; tag.referrerPolicy='no-referrer';
        tag.src='https://www.googletagmanager.com/gtm.js?id='+encodeURIComponent(state.container);
        loaded=true; status='loading';
        tag.onload=()=>{status='loaded';}; tag.onerror=()=>{status='load-failed';};
        document.head.appendChild(tag);
        // GA4 event tag must use this trigger, with automatic page views disabled.
        window.dataLayer.push({ecommerce:null});
        window.dataLayer.push({event:'page_view',analytics_pro:true,...pageContext});
        // Standard Ads conversion only; not a GA4 ecommerce purchase or enhanced conversion.
        if (state.sitewide && state.regionUS && page==='success' && state.commerceDelivery===true && /^[a-f0-9]{64}$/.test(state.purchaseTransaction || '')) {
            window.dataLayer.push({event:'analytics_pro_ads_purchase',transaction_id:state.purchaseTransaction,analytics_pro:true});
        }
    }
    function controls() {
        if (state?.sitewide || !state?.eligible || !approvedContext(state.pages) || document.getElementById('ap-google-privacy')) return;
        const section=document.createElement('section'); section.id='ap-google-privacy';
        section.style.cssText='max-width:960px;margin:12px auto;padding:12px;display:flex;gap:8px;flex-wrap:wrap;align-items:center;justify-content:center;font:14px/1.5 system-ui,sans-serif';
        section.setAttribute('aria-label','Optional Google Analytics');
        const label=document.createElement('span');label.textContent='Optional Google Analytics on reviewed public pages (not advertising or product tracking).';section.append(label);
        const message=document.createElement('span');message.setAttribute('role','status');
        const buttons=[];
        for(const [title,choice] of [['Allow Google Analytics',true],['Reject / withdraw Google Analytics',false]]) {
            const button=document.createElement('button');button.type='button';button.textContent=title;
            button.style.cssText='border:1px solid currentColor;border-radius:5px;padding:6px 12px;background:transparent;cursor:pointer';
            buttons.push(button);section.append(button);
            button.addEventListener('click',async()=>{
                if(busy || (choice && privacySignal())) return;
                busy=true;buttons.forEach(b=>b.disabled=true);
                if(!choice && loaded) gtag('consent','update',DENIED);
                try {
                    await saveConsent(choice);await getState();
                    if(!choice && loaded){location.reload();return;}
                    if(choice) start();
                    message.textContent=state.consent===true?'Allowed':'Not allowed';
                }catch(_){message.textContent='Preference could not be confirmed; reload and retry.';}
                finally{busy=false;buttons.forEach(b=>b.disabled=false);}
            });
        }
        message.textContent=privacySignal()?'Browser privacy preference: disabled':state.consent===true?'Allowed':'Not allowed';
        section.append(message);(document.querySelector('footer')||document.body).append(section);
    }
    async function init(){try{await getState();controls();start();}catch(_){status='state-unavailable';}}
    window.AnalyticsProGoogleTag=Object.freeze({status:()=>({status,configured:state?.configured===true,enabled:state?.enabled===true,eligible:state?.eligible===true,consent:state?.consent??null,sitewide:state?.sitewide===true,worldwide:state?.worldwide===true,mode:state?.mode??null,reason:state?.reason??null,mayLoad:state?.mayLoad===true,regionUS:state?.regionUS===true,optedOut:state?.optedOut===true,storageMode:state?.sitewide?'denied-defaults':'legacy-opt-in',commerceDelivery:state?.commerceDelivery===true})});
    if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init,{once:true});else init();
    window.addEventListener('pageshow',e=>{if(e.persisted && loaded)location.reload();});
})();
