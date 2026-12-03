/* AnalyticsPro 1.3.1 — automatic aggregate or legacy opt-in; no external data layer. */
(function () {
    'use strict';
    const script = document.currentScript;
    if (!script || window.AnalyticsPro) return;
    const endpoints = script.dataset;
    const allowedEvents = new Set(['view_item','view_item_list','select_item','search','view_cart']);
    let state = {enabled:false,allowed:false}, generation = 0, started = false;
    const seen = new Set();
    let miniVisible = false, scanTimer, observer, miniObserver, listContext;
    const endpoint = key => {
        const url = new URL(endpoints[key], location.origin);
        if (url.origin !== location.origin) throw new Error('Invalid analytics endpoint');
        return url;
    };
    async function getState() {
        const r = await fetch(endpoint('apState'), {credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json'}});
        if (!r.ok) throw new Error('Analytics unavailable');
        const data = await r.json();
        state = {enabled:data.enabled === true,allowed:data.allowed === true,anonymousBehavior:data.anonymousBehavior === true,csrf:data.csrf};
        return state;
    }
    function uuid() {
        if (crypto.randomUUID) return crypto.randomUUID();
        return '10000000-1000-4000-8000-100000000000'.replace(/[018]/g, c => (Number(c) ^ crypto.getRandomValues(new Uint8Array(1))[0] & 15 >> Number(c) / 4).toString(16));
    }
    async function post(key, body) {
        const res = await fetch(endpoint(key), {method:'POST',credentials:'same-origin',cache:'no-store',keepalive:key==='apEvents',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':state.csrf||''},body:JSON.stringify(body)});
        if (!res.ok) throw new Error('Analytics request failed');
        return res;
    }
    function listKind() { return endpoints.apPage==='search'?'search':document.querySelector('[data-ap-category]')?'category':'other'; }
    async function track(event, items=[], list=listKind()) {
        if (!state.enabled || !state.allowed || !allowedEvents.has(event)) return;
        try {
            const ids = Array.from(new Set(items.map(Number).filter(x=>Number.isSafeInteger(x)&&x>0))).slice(0,100);
            const payload = state.anonymousBehavior ? {event,items:ids,list} : {event,event_id:uuid(),items:ids,list};
            await post('apEvents', payload);
            try { window.AnalyticsProGoogleTag?.flushJourney?.(); } catch (_) {}
        } catch (_) { /* never interfere with storefront */ }
    }
    function scan() {
        if (!state.allowed) return;
        const kind=listKind();
        // The URL is used only in memory to reset filter/pagination impressions.
        const context=kind+location.pathname+location.search;
        if(context!==listContext){seen.clear();listContext=context;}
        const fresh=[];
        for (const marker of document.querySelectorAll('[data-ap-card]')) {
            const id=Number(marker.dataset.apCard);
            if (id && !seen.has(id)) {seen.add(id);fresh.push(id);}
        }
        for (let i=0;i<fresh.length;i+=100) track('view_item_list',fresh.slice(i,i+100),kind);
    }
    function watchMini() {
        if (!state.allowed || !('IntersectionObserver' in window)) return;
        if (!miniObserver) miniObserver=new IntersectionObserver(entries=>{
            for (const entry of entries) {
                if (entry.isIntersecting && !miniVisible) {miniVisible=true;track('view_cart');}
                if (!entry.isIntersecting) miniVisible=false;
            }
        });
        for (const node of document.querySelectorAll('[data-ap-mini-cart]')) miniObserver.observe(node);
    }
    function onClick(e) {
        if (!state.allowed || !(e.target instanceof Element)) return;
        const anchor=e.target.closest('a[href]');
        if (!anchor) return;
        try {
            const url=new URL(anchor.href,location.href);
            if (url.origin!==location.origin) return;
            const slug=decodeURIComponent(url.pathname).replace(/\/$/,'').split('/').pop();
            const marker=Array.from(document.querySelectorAll('[data-ap-card]')).find(node=>node.dataset.apSlug===slug);
            if (marker) track('select_item',[Number(marker.dataset.apCard)]);
        } catch (_) {}
    }
    function start() {
        if (started || !state.allowed) return;
        started=true;
        const product=document.querySelector('[data-ap-view-product]');
        if (product) track('view_item',[Number(product.dataset.apViewProduct)]);
        if (endpoints.apPage==='search') track('search'); // raw search terms never collected
        if (endpoints.apPage==='cart') track('view_cart');
        scan(); watchMini();
        observer=new MutationObserver(()=>{clearTimeout(scanTimer);scanTimer=setTimeout(()=>{scan();watchMini();},150);});
        observer.observe(document.body,{childList:true,subtree:true,attributes:true,attributeFilter:['data-ap-card']});
        document.addEventListener('click',onClick,{capture:true,passive:true});
    }
    function stop() {
        state.allowed=false;started=false;seen.clear();clearTimeout(scanTimer);observer?.disconnect();miniObserver?.disconnect();miniVisible=false;
        document.removeEventListener('click',onClick,true);
    }
    function makeConsentUI() {
        if (state.anonymousBehavior || !state.enabled) { document.getElementById('ap-privacy-controls')?.remove(); return; }
        if (document.getElementById('ap-privacy-controls')) return;
        const wrapper=document.createElement('section'); wrapper.id='ap-privacy-controls'; wrapper.style.cssText='max-width:960px;margin:12px auto;padding:12px;font:14px/1.5 system-ui,sans-serif;display:flex;flex-wrap:wrap;gap:8px;align-items:center;justify-content:center';
        wrapper.setAttribute('aria-label','Optional first-party analytics');
        const label=document.createElement('span'); label.textContent='Optional store analytics (never shared with advertising platforms):'; wrapper.append(label);
        const status=document.createElement('span'); status.setAttribute('role','status');
        const buttons=[];
        for (const [title,choice] of [['Allow analytics',true],['Reject analytics',false]]) {
            const button=document.createElement('button');button.type='button';button.textContent=title;button.style.cssText='padding:6px 12px;border:1px solid currentColor;border-radius:5px;background:transparent;cursor:pointer';buttons.push(button);
            button.addEventListener('click',async()=>{
                const version=++generation;buttons.forEach(b=>b.disabled=true);
                if (!choice) stop();
                try { const r=await post('apConsent',{analytics:choice});const data=await r.json();if(version!==generation)return;state.allowed=data.allowed===true;status.textContent=state.allowed?'Allowed':'Rejected';if(state.allowed)start();else stop(); }
                catch(_){stop();status.textContent='Preference could not be saved. Optional collection stopped in this page.';}
                finally{buttons.forEach(b=>b.disabled=false);}
            });wrapper.append(button);
        }
        status.textContent=state.allowed?'Allowed':'Not allowed';wrapper.append(status);
        const footer=document.querySelector('footer'); if(footer)footer.append(wrapper);else document.body.append(wrapper);
    }
    async function init(){try{await getState();makeConsentUI();if(state.allowed)start();}catch(_){stop();}}
    window.AnalyticsPro=Object.freeze({track,refreshConsent:init});
    if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init,{once:true});else init();
    // Reload current consent after browser back/forward cache restoration.
    window.addEventListener('pageshow',e=>{if(e.persisted){stop();init();}});
})();
