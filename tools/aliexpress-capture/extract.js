(() => {
    const text = value => typeof value === 'string' || typeof value === 'number' ? String(value).trim() : '';
    const image = value => {
        try {const u=new URL(text(value),location.href);return u.protocol==='https:' && /(^|\.)(alicdn\.com|aliexpress-media\.com)$/.test(u.hostname) && !u.username && !u.password && !u.port ? u.href : null;}
        catch {return null;}
    };
    const number = value => {
        if(value && typeof value === 'object') value=value.value ?? value.amount;
        if(value === null || value === undefined || value === '') return null;
        const str=text(value).replace(/,/g,'');
        return /^\d+(\.\d+)?$/.test(str) && Number.isFinite(Number(str)) ? Number(str) : null;
    };
    const meta = name => document.querySelector(`meta[property="${name}"],meta[name="${name}"]`)?.content || '';
    const id=location.pathname.match(/\/item\/(\d{5,25})\.html/)?.[1];
    if(!id) {
        const found=new Map();
        for(const link of document.querySelectorAll('a[href*="/item/"]')) {
            let url; try{url=new URL(link.href,location.href);}catch{continue;}
            const productId=url.pathname.match(/\/item\/(\d{5,25})\.html/)?.[1];
            if(!productId || !/(^|\.)aliexpress\.(com|us)$/.test(url.hostname) || found.has(productId)) continue;
            const card=link.closest('[class*="search-card"],[class*="product-card"],[class*="list--gallery"],[class*="search-item"]') || link;
            const img=card.querySelector('img');
            found.set(productId,{id:productId,url:`https://www.aliexpress.com/item/${productId}.html`,name:text(link.title || img?.alt || card.querySelector('h1,h2,h3')?.textContent || link.textContent).slice(0,255) || productId,image:image(img?.src || img?.getAttribute('data-src'))});
            if(found.size>=50) break;
        }
        return {kind:'listing',products:[...found.values()],page:location.href};
    }
    const roots=[window.runParams?.data,window.runParams,window._dida_config_?._init_data_?.data,window._dida_config_?._init_data_,window.__INITIAL_STATE__].filter(Boolean);
    const nodes=[], seen=new WeakSet();
    const visit=(value,depth=0)=>{
        if(!value || typeof value!=='object' || seen.has(value) || depth>6 || nodes.length>4000) return;
        seen.add(value); nodes.push(value);
        for(const child of Object.values(value)) if(child && typeof child==='object')visit(child,depth+1);
    };
    roots.forEach(root=>visit(root));
    const withKey=key=>nodes.find(node=>Object.prototype.hasOwnProperty.call(node,key));
    const schemas=[];
    for(const script of document.querySelectorAll('script[type="application/ld+json"]')) {
        try{const data=JSON.parse(script.textContent);const flatten=value=>{if(Array.isArray(value))value.forEach(flatten);else if(value && typeof value==='object'){schemas.push(value);if(value['@graph'])flatten(value['@graph']);}};flatten(data);}catch{}
    }
    const schema=schemas.find(s=>[].concat(s['@type']||[]).includes('Product')) || {};
    const titleNode=withKey('subject');
    const properties=withKey('productSKUPropertyList')?.productSKUPropertyList || [];
    const prices=withKey('skuPriceList')?.skuPriceList || [];
    const options=[], propertyMap=new Map();
    for(const prop of properties) {
        const label=text(prop.skuPropertyName || prop.propertyName);
        if(!label || options.includes(label))continue;
        options.push(label);
        const values=new Map();
        for(const value of prop.skuPropertyValues || prop.propertyValues || []) {
            values.set(String(value.propertyValueId ?? value.skuPropertyValueId),{label:text(value.propertyValueDefinitionName || value.propertyValueDisplayName || value.propertyValueName),image:image(value.skuPropertyImagePath || value.skuPropertyImageSummPath)});
        }
        propertyMap.set(String(prop.skuPropertyId ?? prop.propertyId),{label,values});
    }
    const variants=[];const warnings=[];
    let currency=text(withKey('currencyCode')?.currencyCode || withKey('currency')?.currency || schema.offers?.priceCurrency || meta('product:price:currency'));
    for(const row of prices) {
        const attributes={};let variantImage=null;
        const parts=text(row.skuAttr).split(';');
        for(const part of parts) {
            const [propertyId,valueId]=part.split(':');const prop=propertyMap.get(propertyId);const value=prop?.values.get((valueId || '').split('#')[0]);
            if(prop && value?.label){attributes[prop.label]=value.label;variantImage ||= value.image;}
        }
        if(!options.length || Object.keys(attributes).length!==options.length)continue;
        const price=row.skuVal || row;
        const cost=number(price.skuAmount ?? price.skuPrice ?? price.price);
        const quantity=number(price.availQuantity ?? price.availableStock ?? price.stock);
        currency ||= text(price.skuAmount?.currency);
        variants.push({gtin:text(row.gtin || row.gtin12 || row.gtin13 || row.gtin14 || row.upc || row.ean),mpn:text(row.mpn),source_id:text(row.skuId || row.skuID),sku:`EA-AE-${id}-${variants.length+1}`,attributes,cost,quantity:Number.isInteger(quantity)?quantity:null,shipping_cost:0,weight:0,image:variantImage});
    }
    const knownImages=withKey('imagePathList')?.imagePathList || withKey('imageList')?.imageList || schema.image || [];
    const images=[...new Set([].concat(knownImages).map(img=>image(typeof img==='object'?img.url || img.imagePath:img)).filter(Boolean))].slice(0,20);
    if(!images.length)for(const img of document.querySelectorAll('[class*="slider--"] img,[class*="images-view"] img')){const url=image(img.src || img.getAttribute('data-src'));if(url && !images.includes(url))images.push(url);if(images.length===20)break;}
    if(!images.length && image(meta('og:image')))images.push(image(meta('og:image')));
    const descriptionNode=document.querySelector('#product-description .detail-desc-decorate-richtext,#product-description .detail-desc-decorate,.product-description,[class*="description--product-description"],#product-description');
    const description=text(withKey('descriptionHtml')?.descriptionHtml || descriptionNode?.innerHTML || schema.description);
    const name=text(titleNode?.subject || withKey('productTitle')?.productTitle || schema.name || document.querySelector('h1')?.textContent || meta('og:title')).slice(0,255);
    const simplePrice=prices[0]?.skuVal || prices[0] || {};
    const quantity=number(simplePrice.availQuantity ?? withKey('totalAvailQuantity')?.totalAvailQuantity);
    const offers=Array.isArray(schema.offers)?schema.offers[0]:schema.offers || {};
    const cost=number(simplePrice.skuAmount ?? simplePrice.skuPrice ?? offers.price ?? meta('product:price:amount'));
    const reviews=[];
    for(const review of [].concat(schema.review || [])) {
        const rating=number(review.reviewRating?.ratingValue);const comment=text(review.reviewBody || review.description);
        if(Number.isInteger(rating) && rating>=1 && rating<=5 && comment) reviews.push({name:text(review.author?.name || review.author || 'AliExpress buyer').slice(0,100),rating,comment:comment.slice(0,5000),title:text(review.name).slice(0,180)});
    }
    for(const node of document.querySelectorAll('[class*="feedback--item"],[class*="review--item"],.feedback-item')) {
        const comment=text(node.querySelector('[class*="content"],.buyer-feedback')?.textContent);
        const rating=number(node.querySelector('[data-rating]')?.getAttribute('data-rating'));
        if(comment && Number.isInteger(rating) && rating>=1 && rating<=5 && !reviews.some(r=>r.comment===comment))reviews.push({name:text(node.querySelector('[class*="user"],.user-name')?.textContent || 'AliExpress buyer').slice(0,100),rating,comment:comment.slice(0,5000),title:''});
    }
    const specifications={};
    for(const prop of withKey('props')?.props || withKey('productPropList')?.productPropList || []) {
        const key=text(prop.attrName || prop.name),value=text(prop.attrValue || prop.value);
        if(key && value && Object.keys(specifications).length<60)specifications[key.slice(0,80)]=value.slice(0,500);
    }
    if(!roots.length)warnings.push('Structured product data was not exposed. Confirm the product type and supply any missing options and quantities manually.');
    if(options.length && !variants.length)warnings.push('Options were found but exact combinations were not available. Add actual supplier variants before importing.');
    if(variants.length !== prices.length && options.length)warnings.push('Some supplier SKU rows could not be mapped. Compare the captured variants with the supplier page.');
    if(!description)warnings.push('Open the description section and capture again, or enter the description manually.');
    if(!reviews.length)warnings.push('No individual reviews were available. Open the reviews section and capture again, or add verified reviews using CSV.');
    warnings.push('Confirm US shipping, standard unit costs, shipping cost and available quantity. Welcome discounts and displayed price ranges are not reliable supplier costs.');
    return {kind:'product',warnings,product:{gtin:text(schema.gtin || schema.gtin8 || schema.gtin12 || schema.gtin13 || schema.gtin14 || schema.upc || schema.ean),brand:text(schema.brand?.name || schema.brand),mpn:text(schema.mpn),source_url:`https://www.aliexpress.com/item/${id}.html`,name,sku:`EA-AE-${id}`,currency,cost,quantity:Number.isInteger(quantity)?quantity:null,shipping_cost:0,weight:0,description,short_description:text(schema.description).slice(0,5000),meta_title:name,meta_keywords:meta('keywords').slice(0,255),meta_description:meta('description').slice(0,500),images,options,variants,reviews:reviews.slice(0,100),specifications,reviewed:false}};
})();
