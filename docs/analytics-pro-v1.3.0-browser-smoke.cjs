// Node VM doubles: no browser or Laravel instance required.
const vm = require('node:vm');
const fs = require('node:fs');
const assert = require('node:assert/strict');
const code = fs.readFileSync(require('node:path').join(__dirname, '../public/analytics-pro/analytics.js'), 'utf8');
async function simulate(state) {
    const requests = [], controls = [];
    const location = new URL('https://example.test/sample');
    const marker = {dataset:{apViewProduct:'12'}};
    function createElement() { return {style:{},setAttribute(){},append(){},addEventListener(){},remove(){},id:''}; }
    const document = {
        currentScript:{dataset:{apState:'/analytics-pro/state',apConsent:'/analytics-pro/consent',apEvents:'/analytics-pro/events',apPage:'other'}},
        readyState:'complete', body:{append(node){controls.push(node);}},
        querySelector(sel){return sel==='[data-ap-view-product]'?marker:null;},
        querySelectorAll(){return [];}, getElementById(){return null;}, createElement,
        addEventListener(){},removeEventListener(){},
    };
    const window = {addEventListener(){}};
    const context = {document,window,location,URL,Set,Number,Array,JSON,crypto:{randomUUID:()=> '00000000-0000-4000-8000-000000000001'},MutationObserver:class{observe(){}disconnect(){}},fetch:async(url, options)=>{requests.push({path:url.pathname,body:options.body?JSON.parse(options.body):null});return {ok:true,json:async()=>state};},clearTimeout,setTimeout};
    vm.runInNewContext(code, context);
    await new Promise(resolve=>setImmediate(resolve));
    return {requests,controls};
}
(async()=>{
    const auto=await simulate({enabled:true,allowed:true,anonymousBehavior:true,csrf:'test'});
    assert.equal(auto.controls.length,0);
    assert.deepEqual(auto.requests.find(x=>x.path.endsWith('/events')).body,{event:'view_item',items:[12]});
    console.log('PASS automatic mode sends aggregate input without consent UI or event UUID');
    const off=await simulate({enabled:false,allowed:false,anonymousBehavior:false,csrf:'test'});
    assert.equal(off.controls.length,0); assert.equal(off.requests.length,1);
    console.log('PASS disabled mode sends no event and renders no consent UI');
    const legacy=await simulate({enabled:true,allowed:false,anonymousBehavior:false,csrf:'test'});
    assert.equal(legacy.controls.length,1);assert.equal(legacy.requests.length,1);
    console.log('PASS legacy mode retains opt-in controls and waits for consent');
    const accepted=await simulate({enabled:true,allowed:true,anonymousBehavior:false,csrf:'test'});
    assert.equal(accepted.controls.length,1);assert.ok(accepted.requests.find(x=>x.path.endsWith('/events')).body.event_id);
    console.log('PASS accepted legacy mode preserves existing individual event ID');
})().catch(error=>{console.error(error);process.exit(1);});
