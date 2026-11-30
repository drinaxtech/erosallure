// Offline simulated browser tests; does not request Google or a live storefront.
const fs=require('fs'),vm=require('vm'),assert=require('assert/strict');
const source=fs.readFileSync(require('path').join(__dirname,'../public/analytics-pro/google-tag.js'),'utf8');
const approved={configured:true,enabled:true,eligible:true,pages:{home:'/',contact:'/contact-us'},consent:true,container:'GTM-KN6T2RBW',csrf:'synthetic'};
async function run({state=approved,href='https://example.test/',referrer='',privacy=false,existing=false}={}){
 const tags=[],nodes=[],handlers={};
 function node(){return {style:{},append(...c){this.children=(this.children||[]).concat(c);},setAttribute(){},addEventListener(n,f){this[n]=f;}};}
 const footer=node();
 const document={currentScript:{dataset:{apGooglePage:'home',apGoogleState:'/state',apGoogleConsent:'/consent'}},readyState:'complete',referrer,querySelector(s){return s==='footer'?footer:existing?{}:null;},getElementById(){return null;},createElement(type){return node();},head:{appendChild(n){tags.push(n);}},body:footer};
 const location={origin:'https://example.test',href,reload(){}};
 const window={addEventListener(n,f){handlers[n]=f;}};
 const context={window,document,location,navigator:{globalPrivacyControl:privacy},URL,Date,fetch:async()=>({ok:true,json:async()=>state})};
 vm.runInNewContext(source,context);await new Promise(r=>setImmediate(r));
 return {window,tags,footer,status:window.AnalyticsProGoogleTag.status()};
}
(async()=>{
 let r=await run();assert.equal(r.tags.length,1);assert.equal(r.tags[0].src,'https://www.googletagmanager.com/gtm.js?id=GTM-KN6T2RBW');assert.equal(r.tags[0].referrerPolicy,'no-referrer');console.log('PASS real GTM loader with granted consent');
 const d=r.window.dataLayer;assert.equal(d[0][2].analytics_storage,'denied');assert.equal(d[1][2].analytics_storage,'granted');assert.equal(d[1][2].ad_storage,'denied');assert.equal(d[1][2].ad_user_data,'denied');assert.equal(d[1][2].ad_personalization,'denied');assert.equal(d[2].event,'gtm.js');assert.equal(d.filter(x=>x.event==='page_view').length,1);assert.equal(Object.keys(d.at(-1)).sort().join(','),'analytics_pro,event');console.log('PASS consent defaults and one minimal page_view');
 for(const [name,opts] of [['unknown consent',{state:{...approved,consent:null,container:null}}],['rejected consent',{state:{...approved,consent:false,container:null}}],['unapproved page',{state:{...approved,eligible:false}}],['query string',{href:'https://example.test/?q=private'}],['sensitive referrer',{referrer:'https://example.test/private-product'}],['GPC',{privacy:true}],['existing Google tag',{existing:true}],['malformed ID',{state:{...approved,container:'GTM-<script>'}}]]){r=await run(opts);assert.equal(r.tags.length,0);assert.equal(r.window.dataLayer,undefined);console.log('PASS blocked '+name);}
 console.log('10 browser scenarios passed');
})().catch(e=>{console.error(e);process.exit(1);});
