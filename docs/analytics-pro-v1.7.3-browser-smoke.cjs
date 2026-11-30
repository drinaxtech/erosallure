'use strict';
const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict');
const source=fs.readFileSync(require('node:path').join(__dirname,'../public/analytics-pro/google-tag.js'),'utf8');
const base={configured:true,enabled:true,eligible:true,mayLoad:true,sitewide:true,worldwide:true,regionUS:true,journeyEnabled:true,commerceDelivery:true,directGoogle:true,measurementId:'G-TEST',adsId:'AW-123',adsLabel:'testLabel',csrf:'test'};
const tx='a'.repeat(64), id='12345678-0000-4000-8000-000000000001';
const sale={transaction_id:tx,currency:'USD',value:18.3,ads_value:20.3,shipping:0,tax:2,quantity:1,ga4:true,ads:true};
const flush=()=>new Promise(r=>setImmediate(r));
async function run({state={},snapshot={reason:'eligible-pending',purchase:sale,context:'opaque-test-token'},purchase=sale,failJourney=false,failPurchase=false,nav={},page='success',purchaseContext=false}={}) {
 const tags=[],calls=[],timers=new Map();let next=0, removed=false, acknowledged=false;
 const settings={...base,purchaseContextAvailable:purchaseContext,...state};
 const document={currentScript:{dataset:{apGooglePage:page,apGoogleState:'/state',apGoogleConsent:'/consent',apGoogleJourney:'/journey',apGooglePurchase:'/purchase'}},readyState:'complete',visibilityState:'visible',referrer:'',querySelector(selector){if(selector==='[data-ap-google-purchase-snapshot]'&&snapshot)return {dataset:{apGooglePurchaseSnapshot:JSON.stringify(snapshot)},remove(){removed=true;}};return null;},head:{appendChild(tag){tags.push(tag);tag.onload();}},createElement:()=>({}),addEventListener(){}};
 const window={addEventListener(){}};
 vm.runInNewContext(source,{window,document,navigator:nav,location:{origin:'https://example.test',href:'https://example.test/checkout/onepage/success'},URL,Date,Set,Number,Array,Object,JSON,Promise,console,setTimeout:(fn,delay)=>{timers.set(++next,{fn,delay});return next;},clearTimeout:n=>timers.delete(n),fetch:async(url,opts)=>{
  const path=new URL(url).pathname,body=opts?.body?JSON.parse(opts.body):null;calls.push({path,body});
  if(path==='/state')return {ok:true,json:async()=>settings};
  if(path==='/journey'){if(failJourney)return {ok:false,status:503};assert.equal(body.behavior_only,true);return {ok:true,json:async()=>({allowed:true,events:body.ack.length?[]:[{id,name:'add_to_cart',quantity:1,value:18.3,currency:'USD'}]})};}
  if(path==='/purchase'){if(failPurchase)return {ok:false,status:503};if(body.purchase_transaction===tx)acknowledged=true;return {ok:true,json:async()=>({allowed:true,purchase:purchase?{...purchase,ga4:!acknowledged&&purchase.ga4,ads:!acknowledged&&purchase.ads}:null,purchaseReason:purchase?(acknowledged?'already-dispatched':'eligible-pending'):'no-invoice'})};}
  throw Error(path);
 }});await flush();return {window,tags,calls,timers,removed,ack:()=>acknowledged};
}
function events(r,n){return (r.window.dataLayer||[]).filter(x=>x[0]==='event'&&x[1]===n);}
(async()=>{
 let r=await run({failJourney:true});assert.equal(events(r,'purchase').length,1);assert.equal(events(r,'conversion').length,1);assert.equal(events(r,'purchase')[0][2].value,18.3);assert.equal(events(r,'conversion')[0][2].value,20.3);assert.equal(events(r,'purchase')[0][2].currency,'USD');assert.equal(events(r,'purchase')[0][2].items[0].quantity,1);assert.equal(r.window.AnalyticsProGoogleTag.status().pollStatus,'request-failed');assert.equal(r.window.AnalyticsProGoogleTag.status().purchasePollStatus,'ok');assert.equal(r.ack(),true);assert.equal(r.removed,true);assert.equal(r.window.AnalyticsProGoogleTag.status().version,'1.7.3');assert.ok(!JSON.stringify(r.window.dataLayer).includes('opaque-test-token'));console.log('PASS actual controller snapshot emits once, correct GA4/Ads values, independent ack during failed journey cache');
 r=await run({snapshot:null,failJourney:true});assert.equal(events(r,'purchase').length,1);assert.equal(events(r,'conversion').length,1);const pending=[...r.timers.values()].find(x=>x.delay===250);assert.ok(pending);await pending.fn();await flush();assert.equal(events(r,'purchase').length,1);assert.equal(r.ack(),true);console.log('PASS dedicated endpoint recovers missing marker and deduplicates');
 r=await run({failPurchase:true});assert.equal(events(r,'purchase').length,1);assert.equal(r.window.AnalyticsProGoogleTag.status().purchasePollStatus,'request-failed');console.log('PASS snapshot survives independent purchase endpoint failure; retry scheduled');
 r=await run({snapshot:{reason:'no-invoice',purchase:null,context:'opaque-test-token'},purchase:null});assert.equal(events(r,'purchase').length,0);assert.equal(events(r,'conversion').length,0);assert.equal(r.window.AnalyticsProGoogleTag.status().initialPurchaseReason,'no-invoice');assert.equal(r.window.AnalyticsProGoogleTag.status().purchaseReason,'no-invoice');console.log('PASS unpaid order not counted');
 r=await run({state:{regionUS:false,adsId:null,adsLabel:null,commerceDelivery:false},snapshot:{reason:'eligible-pending',context:'opaque-test-token',purchase:{...sale,ads:false}},purchase:{...sale,ads:false}});assert.equal(events(r,'purchase').length,1);assert.equal(events(r,'conversion').length,0);console.log('PASS existing Ads region guard remains independent of GA4');
 r=await run({nav:{globalPrivacyControl:true}});assert.equal(r.tags.length,0);assert.equal(r.calls.length,1);console.log('PASS opt-out blocks all external dispatch');
 r=await run({state:{journeyEnabled:false}});assert.equal(events(r,'purchase').length,0);assert.equal(r.calls.length,1);console.log('PASS master journey disabled');
 r=await run({state:{directGoogle:false,container:'GTM-TEST'}});assert.equal(r.window.dataLayer.filter(x=>x.event==='purchase').length,1);assert.equal(r.window.dataLayer.filter(x=>x.event==='analytics_pro_ads_purchase').length,1);console.log('PASS GTM mode');
 r=await run({page:'other',snapshot:null,purchaseContext:true});assert.equal(events(r,'purchase').length,1);console.log('PASS authorized delayed payment on later page');
 r=await run({page:'other',snapshot:null});assert.equal(r.calls.filter(x=>x.path==='/purchase').length,0);console.log('PASS unrelated page has no purchase polling');
})().catch(e=>{console.error(e);process.exitCode=1;});
