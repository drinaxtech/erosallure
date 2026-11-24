#!/usr/bin/env python3
import json, pathlib, re, collections
from decimal import Decimal, ROUND_CEILING
D=Decimal
p=pathlib.Path(__file__).resolve().parents[1]/'database/data/erosallure_20261124'
m=json.loads((p/'catalog.json').read_text()); media=json.loads((p/'media-manifest.json').read_text()); s=json.loads((p/'summary.json').read_text())
assert m['source_count']==889
assert len(m['products'])==s['candidates']==699
assert s['candidates']+s['excluded']==889
names={x['file'] for x in media}; assert len(names)==len(media)
skus=set(); parents=0; children=0; enabled=0; disabled=0
for x in m['products']:
    assert x['sku'] not in skus; skus.add(x['sku']);parents+=1
    assert x['gallery'] and all(y in names for y in x['gallery'])
    assert str(x['category_id']) in m['category_map'] and m['category_map'][str(x['category_id'])]==x['category_name']
    cost=D(str(x['supplier_cost']))+D(str(x['shipping_cost']))
    price=max((cost+D('6.25')+D('5')+D('.49'))/D('.9651')+D(5),cost*D('2.5'),cost+D(20)).quantize(D('.01'),rounding=ROUND_CEILING)
    assert D(str(x['example_sale_price_g5']))==price
    assert 'aliexpress' not in (x['name']+' '+x['description']+' '+x['meta_description']).lower()
    opts={a['code']:{o['key'] for o in a['options']} for a in x['axes']};active=collections.defaultdict(set);combos=set()
    for v in x['variants']:
        assert v['sku'] not in skus;skus.add(v['sku']);children+=1
        combo=tuple(sorted(v['options'].items()));assert combo not in combos;combos.add(combo)
        if v['image']:assert v['image'] in names
        for a,k in v['options'].items():
            assert k in opts[a]
            if v['enabled']:active[a].add(k)
        if v['enabled']:enabled+=1
        else:disabled+=1
    assert all(len(a)<=9 for a in active.values())
    if x['variant_mode']=='multi_axis_review':assert len(x['variants'])<=1
assert children==s['variants'] and enabled==s['enabled_variants'] and disabled==s['disabled_variants']
print(f'PASS: {parents} parents, {children} children, {enabled} eligible enabled, {disabled} limited or unavailable, {len(names)} image keys; price floor, option cap, SKU uniqueness, links and media manifest validated.')
