document.getElementById('open').addEventListener('click', async () => {
    const button=document.getElementById('open'); button.disabled=true;
    try {
        const [tab]=await chrome.tabs.query({active:true,currentWindow:true});
        const response=await chrome.runtime.sendMessage({type:'ea-open',tabId:tab.id});
        if(response.error) throw new Error(response.error);
        window.close();
    } catch(error) {document.getElementById('status').textContent=error.message;button.disabled=false;}
});
