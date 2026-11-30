// Offline browser-adapter contract test (Node VM, simulated DOM, fetch, timers and Google loader).
'use strict';
const fs=require('node:fs'), vm=require('node:vm'), assert=require('node:assert/strict');
const source=fs.readFileSync(require('node:path').join(__dirname,'../public/analytics-pro/google-tag.js'),'utf8');
const baseline={configured:true,enabled:true,eligible:true,mayLoad:true,sitewide:true,worldwide:true,regionUS:true,journeyEnabled:true,commerceDelivery:true,directGoogle:true,measurementId:'G-TEST',adsId:'AW-123',adsLabel:'testLabel',csrf:'token'};
const tx='a'.repeat(64), eventId='12345678-0000-4000-8000-000000000001';
async function run(overrides={},navigator={},conflict=false,token=null) {
    const tags=[],calls=[],timers=[],listeners={};let fetchCount=0;
    const state={...baseline,...overrides};
    const document={currentScript:{dataset:{apGooglePage:'success',apGoogleState:'/state',apGoogleConsent:'/consent',apGoogleJourney:'/journey'}},readyState:'complete',visibilityState:'visible',referrer:'',querySelector:(selector)=>selector==='[data-ap-google-success-context]'?(token?{dataset:{apGoogleSuccessContext:token},remove(){}}:null):conflict?{}:null,head:{appendChild(tag){tags.push(tag);tag.onload();}},createElement:()=>({}),addEventListener:(e,fn)=>listeners[e]=fn};
    const window={addEventListener:(e,fn)=>listeners[e]=fn};
    const context={window,document,navigator,location:{origin:'https://example.test',href:'https://example.test/checkout/success'},URL,Date,Set,Number,Array,Object,Promise,console,setTimeout:(fn,delay)=>{timers.push({fn,delay});return timers.length;},clearTimeout:()=>{},fetch:async(url,options)=>{calls.push([String(url),options]);if(String(url).includes('/state'))return {ok:true,json:async()=>state};fetchCount++;return {ok:true,json:async()=>({allowed:true,events:[{id:eventId,name:'add_to_cart',quantity:2,currency:'USD',value:24.50}],purchaseReason:'eligible-pending',purchase:{transaction_id:tx,currency:'USD',value:55.99,ads_value:59.99,tax:4,shipping:0,quantity:2,ga4:true,ads:true}})};}};
    vm.runInNewContext(source,context);await new Promise(resolve=>setImmediate(resolve));
    return {window,tags,calls,timers,listeners,fetchCount};
}
(async()=>{
    let r=await run();let args=r.window.dataLayer.map(x=>Array.from(x));
    assert.match(r.tags[0].src,/gtag\/js\?id=G-TEST$/);assert.equal(args[0][0],'consent');assert.equal(args[0][2].analytics_storage,'denied');
    assert.equal(args.filter(x=>x[0]==='event'&&x[1]==='page_view').length,1);
    assert.equal(args.filter(x=>x[0]==='event'&&x[1]==='purchase').length,1);
    const sale=args.find(x=>x[0]==='event'&&x[1]==='purchase')[2];assert.equal(sale.transaction_id,tx);assert.equal(sale.value,55.99);assert.equal(sale.items[0].quantity,2);assert.equal(sale.items[0].price*2,sale.value);assert.equal(sale.tax,4);assert.equal(sale.shipping,0);assert.equal(args.find(x=>x[0]==='event'&&x[1]==='conversion')[2].value,59.99);const cart=args.find(x=>x[0]==='event'&&x[1]==='add_to_cart')[2];assert.equal(cart.value,24.50);assert.equal(cart.items[0].quantity,2);assert.equal(cart.items[0].price,12.25);assert.equal(sale.items[0].item_id,'store_item');
    assert.equal(args.filter(x=>x[0]==='event'&&x[1]==='conversion').length,1);
    assert.equal(args.find(x=>x[0]==='event'&&x[1]==='conversion')[2].send_to,'AW-123/testLabel');
    assert.equal(r.window.AnalyticsProGoogleTag.status().status,'loaded');
    await r.timers.at(-1).fn();await new Promise(resolve=>setImmediate(resolve));args=r.window.dataLayer.map(x=>Array.from(x));
    assert.equal(args.filter(x=>x[0]==='event'&&x[1]==='purchase').length,1);
    assert.equal(args.filter(x=>x[0]==='event'&&x[1]==='add_to_cart').length,1);
    assert.equal(args.filter(x=>x[0]==='event'&&x[1]==='conversion').length,1);
    const ack=JSON.parse(r.calls.filter(x=>x[0].endsWith('/journey')).at(-1)[1].body);assert.equal(ack.ack[0],eventId);assert.equal(ack.purchase_transaction,tx);
    console.log('PASS direct Google initialization, denied defaults, generic data, purchase/Ads, retry dedup and acknowledgment');
    r=await run({directGoogle:false,container:'GTM-TEST'});assert.match(r.tags[0].src,/gtm\.js\?id=GTM-TEST$/);assert.equal(r.window.dataLayer.filter(x=>x.event==='purchase').length,1);assert.equal(r.window.dataLayer.filter(x=>x.event==='analytics_pro_ads_purchase').length,1);console.log('PASS GTM mode and custom event payloads');
    r=await run({}, {globalPrivacyControl:true});assert.equal(r.tags.length,0);console.log('PASS browser GPC');
    r=await run({optedOut:true});assert.equal(r.tags.length,0);console.log('PASS saved opt-out');
    r=await run({}, {}, true);assert.equal(r.tags.length,0);assert.equal(r.window.AnalyticsProGoogleTag.status().status,'conflicting-tag');console.log('PASS existing Google tag conflict protection');
    r=await run({journeyEnabled:false,commerceDelivery:false});assert.equal(r.calls.length,1);console.log('PASS page-only mode, no journey polling');
    r=await run({}, {}, false, 'opaque-test-token');
    assert.equal(r.window.AnalyticsProGoogleTag.status().successContextPresent,true);
    assert.equal(JSON.parse(r.calls.find(x=>x[0].endsWith('/journey'))[1].body).success_context,'opaque-test-token');
    assert.ok(!JSON.stringify(r.window.dataLayer).includes('opaque-test-token'));
    console.log('PASS success context same-origin only, never placed in data layer');
    console.log('All simulated browser checks passed.');
})().catch(e=>{console.error(e);process.exitCode=1;});
