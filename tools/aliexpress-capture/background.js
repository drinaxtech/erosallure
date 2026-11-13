const validPage = value => {
    try {const url = new URL(value); return url.protocol === 'https:' && /(^|\.)aliexpress\.(com|us)$/.test(url.hostname);}
    catch {return false;}
};
const capture = async tabId => {
    const tab = await chrome.tabs.get(tabId);
    if (!validPage(tab.url)) throw new Error('Open an AliExpress product, search or category page first.');
    const result = await chrome.scripting.executeScript({target:{tabId},world:'MAIN',files:['extract.js']});
    await chrome.scripting.executeScript({target:{tabId},files:['panel.js']});
    const css=await (await fetch(chrome.runtime.getURL('panel.css'))).text();
    await chrome.tabs.sendMessage(tabId,{type:'ea-show',capture:result[0]?.result,css});
};
chrome.runtime.onMessage.addListener((message,sender,sendResponse) => {
    const run = async () => {
        if (message.type === 'ea-open') {await capture(message.tabId); return {ok:true};}
        if (!sender.tab || !validPage(sender.tab.url)) throw new Error('Unsupported page.');
        if (message.type === 'ea-recapture') {await capture(sender.tab.id); return {ok:true};}
        if (message.type === 'ea-next') {
            const state=await chrome.storage.local.get(['eaQueue']); const queue=state.eaQueue || [];
            const next=queue.shift(); if(!next) return {done:true};
            if(!validPage(next)) throw new Error('Invalid product link.');
            await chrome.storage.local.set({eaQueue:queue,eaOpenTab:sender.tab.id});
            await chrome.tabs.update(sender.tab.id,{url:next});
            return {ok:true};
        }
        return {ok:false};
    };
    run().then(sendResponse).catch(error=>sendResponse({error:error.message}));
    return true;
});
chrome.tabs.onUpdated.addListener(async (tabId,changeInfo,tab) => {
    if(changeInfo.status !== 'complete' || !validPage(tab.url)) return;
    const state=await chrome.storage.local.get('eaOpenTab');
    if(state.eaOpenTab !== tabId) return;
    await chrome.storage.local.remove('eaOpenTab');
    try {await capture(tabId);} catch { }
});
