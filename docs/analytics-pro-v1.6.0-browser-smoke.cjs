// Offline simulated browser tests; does not request Google or a live storefront.
const fs=require('fs'),vm=require('vm'),assert=require('assert/strict');
const source=fs.readFileSync(require('path').join(__dirname,'../public/analytics-pro/google-tag.js'),'utf8');
const approved={configured:true,enabled:true,eligible:true,mayLoad:true,pages:{home:'/',contact:'/contact-us'},consent:true,container:'GTM-KN6T2RBW',csrf:'synthetic'};
async function run({state=approved,href='https://example.test/',referrer='',privacy=false,existing=false,page='home'}={}){
 const tags=[],nodes=[],handlers={};
 function node(){return {style:{},append(...c){this.children=(this.children||[]).concat(c);},setAttribute(){},addEventListener(n,f){this[n]=f;}};}
 const footer=node();
 const document={currentScript:{dataset:{apGooglePage:page,apGoogleState:'/state',apGoogleConsent:'/consent'}},readyState:'complete',referrer,querySelector(s){return s==='footer'?footer:existing?{}:null;},getElementById(){return null;},createElement(type){return node();},head:{appendChild(n){tags.push(n);}},body:footer};
 const location={origin:'https://example.test',href,reload(){}};
 const window={addEventListener(n,f){handlers[n]=f;}};
 const context={window,document,location,navigator:{globalPrivacyControl:privacy},URL,Date,fetch:async()=>({ok:true,json:async()=>state})};
 vm.runInNewContext(source,context);await new Promise(r=>setImmediate(r));
 return {window,tags,footer,status:window.AnalyticsProGoogleTag.status()};
}
(async()=>{
 let r=await run();assert.equal(r.tags.length,1);assert.equal(r.tags[0].src,'https://www.googletagmanager.com/gtm.js?id=GTM-KN6T2RBW');assert.equal(r.tags[0].referrerPolicy,'no-referrer');console.log('PASS real GTM loader with granted consent');
 const d=r.window.dataLayer;assert.equal(d[0][2].analytics_storage,'denied');assert.equal(d[1][2].analytics_storage,'granted');assert.equal(d[1][2].ad_storage,'denied');assert.equal(d[1][2].ad_user_data,'denied');assert.equal(d[1][2].ad_personalization,'denied');assert.equal(d.filter(x=>x.event==='gtm.js').length,1);assert.equal(d.filter(x=>x.event==='page_view').length,1);assert.equal(Object.keys(d.at(-1)).sort().join(','),'analytics_pro,event');console.log('PASS consent defaults and one minimal page_view');
 for(const [name,opts] of [['unknown consent',{state:{...approved,consent:null,container:null}}],['rejected consent',{state:{...approved,consent:false,container:null}}],['unapproved page',{state:{...approved,eligible:false}}],['query string',{href:'https://example.test/?q=private'}],['sensitive referrer',{referrer:'https://example.test/private-product'}],['GPC',{privacy:true}],['existing Google tag',{existing:true}],['malformed ID',{state:{...approved,container:'GTM-<script>'}}]]){r=await run(opts);assert.equal(r.tags.length,0);assert.equal(r.window.dataLayer,undefined);console.log('PASS blocked '+name);}
 const auto={...approved,sitewide:true,regionUS:true,consent:null,pages:{},mayLoad:true};
 r=await run({state:auto,page:'other',href:'https://example.test/product?variant=123',referrer:'https://example.test/category'});
 assert.equal(r.tags.length,1);assert.equal(r.footer.children,undefined);assert.equal(r.window.dataLayer.filter(x=>x.event==='page_view').length,1);assert.equal(r.window.dataLayer.filter(x=>x[0]==='consent'&&x[1]==='update').length,0);console.log('PASS automatic US sitewide, no prompt, no fake opt-in');
 r=await run({state:{...auto,regionUS:false},page:'other'});assert.equal(r.tags.length,0);assert.equal(r.status.status,'us-region-unverified');console.log('PASS region fail closed');
 r=await run({state:{...auto,optedOut:true},page:'other'});assert.equal(r.tags.length,0);console.log('PASS stored opt-out');
 r=await run({state:auto,privacy:true});assert.equal(r.tags.length,0);console.log('PASS US browser opt-out');
 r=await run({state:{...auto,enabled:false}});assert.equal(r.tags.length,0);console.log('PASS disabled');
 const purchase={...auto,commerceDelivery:true,purchaseTransaction:'a'.repeat(64)};
 r=await run({state:purchase,page:'success',href:'https://example.test/checkout/onepage/success'});let p=r.window.dataLayer.filter(x=>x.event==='analytics_pro_ads_purchase');assert.equal(p.length,1);assert.equal(p[0].transaction_id,'a'.repeat(64));assert.equal(Object.keys(p[0]).sort().join(','),'analytics_pro,event,transaction_id');console.log('PASS minimal standard Ads event');
 r=await run({state:purchase,page:'other'});assert.equal(r.window.dataLayer.filter(x=>x.event==='analytics_pro_ads_purchase').length,0);console.log('PASS no purchase outside success');
 r=await run({state:{...purchase,purchaseTransaction:'invalid'},page:'success'});assert.equal(r.window.dataLayer.filter(x=>x.event==='analytics_pro_ads_purchase').length,0);console.log('PASS invalid transaction blocked');
 const world={...auto,worldwide:true,regionUS:false,mode:'worldwide',reason:'ready'};
 for(const page of ['home','contact','other','success']){
   r=await run({state:world,page,href:'https://example.test/product?q=private',referrer:'https://example.test/private'});
   assert.equal(r.tags.length,1);assert.equal(r.footer.children,undefined);
   assert.equal(r.window.dataLayer.filter(x=>x.event==='page_view').length,1);
   assert.equal(r.window.dataLayer.filter(x=>x[0]==='consent'&&x[1]==='update').length,0);
   const pv=r.window.dataLayer.find(x=>x.event==='page_view');
   assert.equal(pv.page_location,'https://example.test/');assert.equal(pv.page_title,'Storefront');assert.equal(pv.page_referrer,'');
   assert.equal(r.status.worldwide,true);assert.equal(r.status.regionUS,false);assert.equal(r.status.mayLoad,true);
   r.tags[0].onload();assert.equal(r.window.AnalyticsProGoogleTag.status().status,'loaded');
   console.log('PASS worldwide without country header: '+page);
 }
 for(const opts of [{state:{...world,mayLoad:false}},{state:{...world,optedOut:true}},{state:world,privacy:true},{state:{...world,enabled:false}}]){
   r=await run(opts);assert.equal(r.tags.length,0);console.log('PASS worldwide respects authorization / opt-out / master switch');
 }
 r=await run({state:{...world,commerceDelivery:true,purchaseTransaction:'a'.repeat(64)},page:'success'});assert.equal(r.window.dataLayer.filter(x=>x.event==='analytics_pro_ads_purchase').length,0);console.log('PASS worldwide does not expand Ads purchase eligibility');
 console.log('27 browser scenarios passed');
})().catch(e=>{console.error(e);process.exit(1);});
