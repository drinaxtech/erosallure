(() => {
    if (globalThis.__eaPanelInstalled) return;
    globalThis.__eaPanelInstalled=true;
    let host,root,capture,product,status,cssText,dirty=false;
    const copy=value=>JSON.parse(JSON.stringify(value));
    const el=(tag,text='',props={})=>{const node=document.createElement(tag);if(text)node.textContent=text;Object.assign(node,props);return node;};
    const action=(label,fn,primary=false)=>{const button=el('button',label,{type:'button',className:primary?'primary':''});button.addEventListener('click',async()=>{button.disabled=true;try{await fn();}catch(error){status.textContent=error.message;}finally{button.disabled=false;}});return button;};
    const field=(label,value,set,type='text')=>{const wrap=el('label',label);const input=el(type==='textarea'?'textarea':'input','',{value:value ?? '',...(type==='textarea'?{}:{type})});if(type==='number'){input.min='0';input.step='any';}input.addEventListener('input',()=>{set(type==='number'?(input.value===''?null:Number(input.value)):input.value);dirty=true;});wrap.append(input);return wrap;};
    const section=(title)=>{const details=el('details');details.append(el('summary',title));return details;};
    const send=async message=>{const result=await chrome.runtime.sendMessage(message);if(result.error)throw new Error(result.error);return result;};
    const save=async()=>{
        const {eaCaptures=[]}=await chrome.storage.local.get('eaCaptures');
        const index=eaCaptures.findIndex(row=>row.source_url===product.source_url);
        if(index<0 && eaCaptures.length>=50)throw new Error('Export or remove saved captures before adding more. A file supports 50 products.');
        const value=copy(product);value.reviewed=false;
        if(index>=0)eaCaptures[index]=value;else eaCaptures.push(value);
        await chrome.storage.local.set({eaCaptures});dirty=false;status.textContent=`Saved. ${eaCaptures.length} product(s) ready to export.`;
    };
    const exportFile=async()=>{
        const {eaCaptures=[]}=await chrome.storage.local.get('eaCaptures');
        if(!eaCaptures.length)throw new Error('Save at least one product first.');
        const blob=new Blob([JSON.stringify({version:1,products:eaCaptures},null,2)],{type:'application/json'});
        const url=URL.createObjectURL(blob);const link=el('a','',{href:url,download:'ErosAllure-AliExpress-Captures.json'});root.append(link);link.click();link.remove();setTimeout(()=>URL.revokeObjectURL(url),1000);
        status.textContent='Exported. Upload the JSON file in Catalog > AliExpress Import in your dashboard.';
    };
    const gallery=()=>{
        const wrap=section(`Gallery images (${product.images.length})`);const grid=el('div','',{className:'gallery'});
        product.images.forEach((url,index)=>{const tile=el('div','',{className:'tile'});tile.append(el('img','',{src:url,alt:product.name,referrerPolicy:'no-referrer'}));tile.append(action('Remove',()=>{product.images.splice(index,1);dirty=true;renderProduct();}));if(index)tile.append(action('Move first',()=>{product.images.unshift(...product.images.splice(index,1));dirty=true;renderProduct();}));grid.append(tile);});
        wrap.append(grid);let newUrl='';wrap.append(field('Add AliExpress image URL','',value=>newUrl=value,'url'));
        wrap.append(action('Add image',()=>{const u=new URL(newUrl);if(u.protocol!=='https:' || !/(^|\.)(alicdn\.com|aliexpress-media\.com)$/.test(u.hostname))throw new Error('Use an HTTPS AliExpress media URL.');if(product.images.length>=20)throw new Error('Use up to 20 gallery images.');if(!product.images.includes(u.href))product.images.push(u.href);dirty=true;renderProduct();}));return wrap;
    };
    const renderProduct=()=>{
        build();
        const content=el('div','',{className:'content'});root.append(content);
        const notice=el('div','',{className:'notice'});for(const warning of capture.warnings || [])notice.append(el('p',warning));content.append(notice);
        const fields=el('div','',{className:'fields'});
        for(const [key,label,type] of [['name','Product name','text'],['sku','Store SKU','text'],['gtin','Manufacturer GTIN / UPC / EAN','text'],['brand','Manufacturer brand','text'],['mpn','Manufacturer part number','text'],['currency','Supplier currency','text'],['cost','Supplier unit cost','number'],['quantity','Available quantity','number'],['shipping_cost','Shipping per unit','number'],['weight','Weight (kg)','number']])fields.append(field(label,product[key],value=>product[key]=value,type));
        content.append(fields,gallery());
        const variants=section(`Options and variants (${product.variants.length})`);
        variants.append(el('p','Only actual supplier combinations belong here. If this product has options but they were not captured, add them before import.'));
        variants.append(field('Option names, separated by commas',product.options.join(', '),value=>{product.options=[...new Set(value.split(',').map(v=>v.trim()).filter(Boolean))];}));
        const variantRows=el('div','',{className:'variant-rows'});
        const drawVariants=()=>{
            variantRows.replaceChildren();
            product.variants.forEach((variant,index)=>{const row=section(variant.sku || `Variant ${index+1}`);const grid=el('div','',{className:'fields'});
                for(const key of ['gtin','mpn'])grid.append(field(key.toUpperCase(),variant[key] || '',value=>variant[key]=value));
                for(const name of product.options)grid.append(field(name,variant.attributes[name],value=>variant.attributes[name]=value));
                for(const [key,label,type] of [['sku','Store SKU','text'],['source_id','Supplier SKU ID','text'],['cost','Unit cost','number'],['quantity','Quantity','number'],['shipping_cost','Shipping per unit','number'],['weight','Weight (kg)','number'],['image','Image URL','url']])grid.append(field(label,variant[key],value=>variant[key]=value,type));
                row.append(grid,action('Remove variant',()=>{product.variants.splice(index,1);dirty=true;drawVariants();}));variantRows.append(row);
            });
        };drawVariants();variants.append(variantRows,action('Add variant',()=>{if(!product.options.length)throw new Error('Enter option names first.');if(product.variants.length>=200)throw new Error('Maximum 200 variants per product.');product.variants.push({sku:product.sku+'-'+(product.variants.length+1),source_id:'',attributes:Object.fromEntries(product.options.map(name=>[name,''])),cost:null,quantity:null,shipping_cost:0,weight:0,image:null});dirty=true;drawVariants();}));content.append(variants);
        const description=section('Descriptions and SEO');for(const [key,label] of [['short_description','Short description (HTML)'],['description','Full description (HTML)'],['meta_title','Meta title'],['meta_keywords','Meta keywords'],['meta_description','Meta description']])description.append(field(label,product[key],value=>product[key]=value,key.includes('description')?'textarea':'text'));content.append(description);
        const reviews=section(`Captured reviews (${product.reviews.length})`);reviews.append(el('p','Only available individual reviews are captured. They enter moderation in your shop with an AliExpress attribution.'));
        product.reviews.forEach((review,index)=>{const row=section(`Review ${index+1}`);row.append(field('Reviewer',review.name,value=>review.name=value),field('Rating, 1 to 5',review.rating,value=>review.rating=value,'number'),field('Title',review.title,value=>review.title=value),field('Review',review.comment,value=>review.comment=value,'textarea'),action('Remove review',()=>{product.reviews.splice(index,1);dirty=true;renderProduct();}));reviews.append(row);});content.append(reviews);
        const footer=el('footer');footer.append(action('Save capture',save,true),action('Save and next',async()=>{await save();const result=await send({type:'ea-next'});if(result.done)status.textContent='Queue finished. Export your saved captures.';}),action('Export saved JSON',exportFile));root.append(footer);
    };
    const renderListing=()=>{
        build();const content=el('div','',{className:'content'});root.append(content);
        content.append(el('p','Select products to review on their detail pages. Prices and options are captured on each product page, not guessed from search cards. Up to 50 visible products are listed.'));
        const selected=new Set();
        for(const row of capture.products || []){const label=el('label','',{className:'listing'});const checkbox=el('input','',{type:'checkbox'});checkbox.addEventListener('change',()=>checkbox.checked?selected.add(row.url):selected.delete(row.url));label.append(checkbox);if(row.image)label.append(el('img','',{src:row.image,alt:'',referrerPolicy:'no-referrer'}));label.append(el('span',row.name));content.append(label);}
        const footer=el('footer');footer.append(action('Review selected products',async()=>{if(!selected.size)throw new Error('Select at least one product.');await chrome.storage.local.set({eaQueue:[...selected]});await send({type:'ea-next'});},true),action('Export saved JSON',exportFile));root.append(footer);
    };
    const build=()=>{
        if(host)host.remove();host=el('div');host.id='ea-capture-panel';host.style.cssText='position:fixed!important;inset:0 0 0 auto!important;width:min(580px,100vw)!important;height:100vh!important;z-index:2147483647!important;display:block!important;';
        root=host.attachShadow({mode:'closed'});const style=el('style',cssText);root.append(style);
        const header=el('header');const heading=el('div');heading.append(el('small','EROSALLURE'),el('h1','AliExpress capture'));header.append(heading,action('Close',()=>{if(dirty){status.textContent='Save your changes before closing, or use Discard edits.';return;}host.remove();}));root.append(header);
        const toolbar=el('div','',{className:'toolbar'});toolbar.append(action('Capture again',async()=>{if(dirty)throw new Error('Save your edits first, or use Discard edits.');await send({type:'ea-recapture'});}),action('Discard edits',async()=>{dirty=false;await send({type:'ea-recapture'});}),action('Saved captures',showSaved));root.append(toolbar);
        status=el('p','',{className:'status'});status.setAttribute('role','status');root.append(status);
        document.documentElement.append(host);
    };
    const showSaved=async()=>{
        if(dirty)throw new Error('Save your edits first.');
        const {eaCaptures=[]}=await chrome.storage.local.get('eaCaptures');build();const content=el('div','',{className:'content'});content.append(el('p',`${eaCaptures.length} captures saved in this browser. Export before removing them.`));root.append(content);
        for(const row of eaCaptures){const item=el('div','',{className:'saved'});item.append(el('strong',row.name || row.sku),action('Edit',()=>{product=copy(row);capture={kind:'product',warnings:[]};renderProduct();}),action('Remove',async()=>{const state=await chrome.storage.local.get('eaCaptures');await chrome.storage.local.set({eaCaptures:(state.eaCaptures || []).filter(p=>p.source_url!==row.source_url)});await showSaved();}));content.append(item);}
        const footer=el('footer');footer.append(action('Export saved JSON',exportFile,true),action('Back to page',()=>capture.kind==='product'?renderProduct():renderListing()));root.append(footer);
    };
    chrome.runtime.onMessage.addListener((message,sender,respond)=>{
        if(message.type!=='ea-show')return;
        if(dirty && host?.isConnected){status.textContent='Save your edits before capturing again.';respond({ok:false});return;}
        capture=message.capture;cssText=message.css;
        if(!capture){respond({error:'No product data returned.'});return;}
        product=capture.kind==='product'?copy(capture.product):null;dirty=false;
        if(product)renderProduct();else renderListing();respond({ok:true});
    });
})();
