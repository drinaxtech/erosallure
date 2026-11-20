(() => {
    const clone = value => JSON.parse(JSON.stringify(value));
    app.component('v-ea-aliexpress', {
        template: '#ea-aliexpress-template',
        data() {
            return {
                boot: window.eaImportBoot, t: window.eaImportBoot.text,
                settings: {...window.eaImportBoot.settings, cloudflare_key: '', groq_key: ''},
                help: false, showSettings: window.eaImportBoot.canSettings && new URLSearchParams(window.location.search).get('settings') === 'ai', drafts: [], current: null, form: {}, tab: 'product',
                tabs: ['product', 'variants', 'images', 'description', 'reviews', 'seo', 'pricing'],
                page: 1, lastPage: 1, total: 0, busy: false, importing: false, paused: false,
                error: '', message: '', dirty: false, confirmDiscard: false, imageUrl: '', provider: 'template', original: null, prices: [],
                productFields: [
                    {key:'name',label:'name'}, {key:'sku',label:'sku'}, {key:'currency',label:'currency'},
                    {key:'cost',label:'cost',number:true}, {key:'quantity',label:'quantity',number:true},
                    {key:'shipping_cost',label:'shipping-cost',number:true}, {key:'weight',label:'weight',number:true},
                ],
            };
        },
        computed: {
            visibleProductFields() { return this.form.options?.length ? this.productFields.filter(field => !['cost','quantity'].includes(field.key)) : this.productFields; },
            targetCurrency() { return this.boot.channels.find(c => c.id === this.form.channel_id)?.currency || this.boot.currency; },
            channelLocales() { return this.boot.channels.find(c => c.id === this.form.channel_id)?.locales || []; },
            channelInventories() {
                const ids = this.boot.channels.find(c => c.id === this.form.channel_id)?.inventory_ids || [];
                return this.boot.inventories.filter(s => ids.includes(s.id));
            },
            previewHtml() {
                return '<!doctype html><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; img-src https://*.alicdn.com https://*.aliexpress-media.com; style-src \'unsafe-inline\'"><style>body{font:16px/1.6 system-ui;color:#123744;padding:16px}img{max-width:100%;height:auto}</style>' + this.form.description;
            },
        },
        mounted() {
            this.load();
            this.leaveGuard = event => { if (this.dirty || this.importing) {event.preventDefault(); event.returnValue = '';} };
            window.addEventListener('beforeunload', this.leaveGuard);
        },
        beforeUnmount() { window.removeEventListener('beforeunload', this.leaveGuard); this.paused = true; },
        methods: {
            changeChannel() {
                const allowed = new Set((this.boot.categories[this.form.channel_id] || []).map(category => Number(category.id)));
                this.form.categories = (this.form.categories || []).filter(id => allowed.has(Number(id)));
                if (!this.channelLocales.some(locale => locale.code === this.form.locale)) {
                    this.form.locale = this.channelLocales[0]?.code || '';
                }
                if (!this.channelInventories.some(source => source.id === this.form.inventory_source_id)) {
                    this.form.inventory_source_id = this.channelInventories.length === 1 ? this.channelInventories[0].id : null;
                }
            },
            async request(path, method = 'GET', body = null) {
                const headers = {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': this.boot.csrf};
                if (body && !(body instanceof FormData)) { headers['Content-Type'] = 'application/json'; body = JSON.stringify(body); }
                const response = await fetch(this.boot.base + path, {method, headers, body, credentials:'same-origin'});
                const data = response.status === 204 ? null : await response.json().catch(() => null);
                if (!response.ok) throw new Error(data?.errors ? Object.values(data.errors).flat().join(' ') : data?.message || this.t['request-failed']);
                if (response.status !== 204 && data === null) throw new Error(this.t['request-failed']);
                return data;
            },
            async perform(action) {
                this.error = ''; this.message = ''; this.busy = true;
                try { return await action(); } catch (error) { this.error = error.message || this.t['request-failed']; }
                finally { this.busy = false; }
            },
            async load(page = this.page) {
                if (this.dirty) { this.error = this.t.unsaved; return; }
                await this.perform(async () => {
                    const data = await this.request('/drafts?page=' + page);
                    this.drafts = data.data; this.page = data.current_page; this.lastPage = data.last_page; this.total = data.total;
                    if (this.current) {
                        const latest = await this.request('/drafts/' + this.current.id);
                        this.apply(latest);
                    } else if (this.drafts.length) this.apply(this.drafts[0]);
                    else this.help = true;
                });
            },
            apply(row) {
                this.current = clone(row); this.form = clone(row.payload); this.original = null; this.dirty = false; this.prices = [];
                this.confirmDiscard = false;
                if (!this.form.attribute_family_id && this.boot.families.length === 1) {this.form.attribute_family_id = this.boot.families[0].id;}
                if (!this.form.inventory_source_id && this.channelInventories.length === 1) {this.form.inventory_source_id = this.channelInventories[0].id;}
            },
            select(row) {
                if (this.dirty) {this.error = this.t.unsaved; return;}
                this.error = ''; this.message = ''; this.apply(row);
            },
            async upload(event) {
                const file = event.target.files[0]; if (!file) return;
                if (this.dirty) {this.error = this.t.unsaved; event.target.value = ''; return;}
                await this.perform(async () => {
                    const data = new FormData(); data.append('file',file);
                    const result = await this.request('/upload','POST',data);
                    const list = await this.request('/drafts'); this.drafts = list.data; this.page = 1; this.total = list.total; this.lastPage = list.last_page;
                    this.apply(result.drafts[0]); this.help=false;
                    if(result.drafts.some(row => row.already_present)) this.message=this.t['duplicates-kept'];
                });
                event.target.value = '';
            },
            async saveDraft() {
                const row = await this.request('/drafts/' + this.current.id,'PUT',{revision:this.current.revision,payload:this.form});
                this.apply(row); this.dirty = false;
                const index = this.drafts.findIndex(r => r.id === row.id); if (index >= 0) this.drafts[index] = clone(row);
                return row;
            },
            async revert() {await this.perform(async()=>{this.apply(await this.request('/drafts/' + this.current.id));});},
            async save() {await this.perform(async () => {await this.saveDraft(); this.message = this.t.saved;});},
            async runImport(row) {
                this.importing = true;
                while (!row.product_id && !this.paused) {
                    row = await this.request('/drafts/' + row.id + '/step','POST',{revision:row.revision});
                    this.current = clone(row);
                    const index = this.drafts.findIndex(r => r.id === row.id); if (index >= 0) this.drafts[index] = clone(row);
                }
                this.apply(row);
                if (row.product_id) this.message = this.t.complete;
                this.importing = false;
            },
            async startImport() {
                this.paused = false;
                await this.perform(async () => {const row = await this.saveDraft(); await this.runImport(row);});
                this.importing = false;
            },
            async importPage() {
                this.paused = false;
                await this.perform(async () => {
                    for (const row of clone(this.drafts).filter(r => r.payload.reviewed && !r.product_id)) {
                        if (this.paused) break;
                        this.apply(row); await this.runImport(row);
                    }
                });
                this.importing = false;
            },
            async discard() {
                await this.perform(async () => {
                    await this.request('/drafts/' + this.current.id,'DELETE',{revision:this.current.revision});
                    this.current = null; this.form = {}; this.dirty = false;
                    const list = await this.request('/drafts'); this.drafts = list.data; this.page=1; this.total=list.total; this.lastPage=list.last_page;
                });
            },
            setOptions(value) {
                const names = [...new Set(value.split(',').map(s => s.trim()).filter(Boolean))].slice(0,5);
                this.form.options = names;
                this.form.variants.forEach(v => {v.attributes = Object.fromEntries(names.map(name => [name,v.attributes[name] || '']));});
                this.form.reviewed = false; this.dirty = true;
            },
            applyCommon() { this.form.variants.forEach(variant=>{variant.shipping_cost=this.form.shipping_cost;variant.weight=this.form.weight;});this.form.reviewed=false;this.dirty=true;this.prices=[]; },
            addVariant() {
                this.form.variants.push({sku:this.form.sku + '-' + (this.form.variants.length + 1),source_id:'',attributes:Object.fromEntries(this.form.options.map(name => [name,''])),cost:null,quantity:null,shipping_cost:this.form.shipping_cost,weight:this.form.weight,image:''});
                this.form.reviewed = false; this.dirty = true;
            },
            safeImage(value) {
                try {const u=new URL(value); return u.protocol==='https:' && /(^|\.)(alicdn\.com|aliexpress-media\.com)$/.test(u.hostname) && !u.username && !u.password && !u.port ? u.href : '';}
                catch {return '';}
            },
            addImage() {
                const url=this.safeImage(this.imageUrl);
                if (!url) {this.error=this.t['image-host'];return;}
                if (!this.form.images.includes(url) && this.form.images.length < 20) this.form.images.push(url);
                this.imageUrl=''; this.dirty=true;
            },
            moveImage(index) {const [url]=this.form.images.splice(index,1);this.form.images.splice(index-1,0,url);this.dirty=true;},
            async calculate() {
                await this.perform(async () => {const result=await this.request('/prices','POST',{formula:this.form.formula,rounding:this.form.rounding,rate:this.form.rate,rows:(this.form.variants.length?this.form.variants:[this.form]).map(v=>({cost:v.cost,shipping_cost:v.shipping_cost}))});this.prices=result.prices;});
            },
            money(value) { return new Intl.NumberFormat('en-US',{style:'currency',currency:this.targetCurrency}).format(value); },
            async rewrite() {
                await this.perform(async () => {
                    const result=await this.request('/rewrite','POST',{provider:this.provider,payload:this.form});
                    this.original=clone(this.form);
                    for(const key of ['description','short_description','meta_title','meta_description']) if(result[key] !== undefined) this.form[key]=result[key];
                    this.form.ai_description = result.provider !== 'template' || !!this.form.ai_description;
                    this.form.reviewed=false; this.dirty=true; this.message=this.t['ai-review'];
                });
            },
            undo() {if(this.original){for(const key of ['description','short_description','meta_title','meta_description','ai_description'])this.form[key]=this.original[key];this.original=null;this.dirty=true;}},
            async saveSettings() {
                await this.perform(async()=>{this.settings={...await this.request('/settings','PUT',this.settings),cloudflare_key:'',groq_key:''};this.message=this.t['settings-saved'];});
            },
        },
    });
})();
