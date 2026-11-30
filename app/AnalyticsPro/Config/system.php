<?php
$rows = [
    ['key'=>'analytics_pro','name'=>'Analytics Pro','info'=>'First-party analytics and tracking setup','sort'=>19],
    ['key'=>'analytics_pro.general','name'=>'General','info'=>'Tracking preferences','sort'=>1],
    ['key'=>'analytics_pro.general.settings','name'=>'Settings','info'=>'Automatic first-party aggregate counts; no shopper choice required in aggregate mode','sort'=>1,'fields'=>[
        ['name'=>'enabled','title'=>'Enable Analytics Pro','type'=>'boolean','default'=>0,'channel_based'=>true,'locale_based'=>false],
        ['name'=>'anonymous_page_views','title'=>'Automatic anonymous page views','info'=>'Daily storefront page-request counts only; no visitor identifiers, cookies or URLs are recorded by this counter.','type'=>'boolean','default'=>1,'channel_based'=>true,'locale_based'=>false],
        ['name'=>'anonymous_behavior','title'=>'Automatic anonymous e-commerce events','info'=>'Enabled by default. Counts events and product quantities in daily aggregates without retaining individual browsing records. Takes priority over legacy opt-in tracking.','type'=>'boolean','default'=>1,'channel_based'=>true,'locale_based'=>false],
        ['name'=>'internal_enabled','title'=>'Enable consented behavioral analytics','info'=>'Legacy detailed opt-in mode; used only when automatic anonymous e-commerce events is off. Leave disabled for automatic-only collection.','type'=>'boolean','default'=>0,'channel_based'=>true,'locale_based'=>false],
        ['name'=>'offline_purchase','title'=>'Count cash on delivery orders as purchases on placement','type'=>'boolean','default'=>0,'channel_based'=>true,'locale_based'=>false],
        ['name'=>'retention_days','title'=>'Event retention days (7–90)','type'=>'number','default'=>30,'validation'=>'required|integer|min:7|max:90','channel_based'=>true,'locale_based'=>false],
        ['name'=>'dashboard','title'=>'Reports and provider credentials','type'=>'blade','path'=>'analytics-pro::configuration-link'],
    ]],
    ['key'=>'analytics_pro.integrations','name'=>'Integrations','info'=>'Provider IDs, restricted GTM page measurement and read-only GA4 reporting','sort'=>2],
];
foreach (require __DIR__.'/platforms.php' as $key=>$platform) {
    $fields = [];
    foreach ($platform['fields'] as $name=>$title) {
        // Bagisto forwards validation strings to VeeValidate. Keep browser-compatible
        // rules here; strict Laravel-only ID patterns run before configuration is saved.
        $rule = 'nullable|max:128';
        $fields[]=['name'=>$name,'title'=>$title,'type'=>'text','validation'=>$rule,'channel_based'=>true,'locale_based'=>false];
    }
    if ($key === 'gtm') {
        $fields[]=['name'=>'live_enabled','title'=>'Enable restricted GTM page measurement','info'=>'Loads the reviewed analytics-only container after separate visitor opt-in; never exports commerce events.','type'=>'boolean','default'=>0,'channel_based'=>true,'locale_based'=>false];
        $fields[]=['name'=>'reviewed_home','title'=>'Approve homepage for GTM measurement','info'=>'Enable only after confirming this page and container are permitted for non-advertising analytics; disable if the page reveals sensitive activity.','type'=>'boolean','default'=>0,'channel_based'=>true,'locale_based'=>false];
        $fields[]=['name'=>'reviewed_contact','title'=>'Approve contact page for GTM measurement','info'=>'Enable only after privacy review. Do not configure form or user-data collection in GTM.','type'=>'boolean','default'=>0,'channel_based'=>true,'locale_based'=>false];
    }
    $fields[]=['name'=>'credentials','title'=>'Secure credentials and status','type'=>'blade','path'=>'analytics-pro::configuration-link'];
    $rows[]=['key'=>'analytics_pro.integrations.'.$key,'name'=>$platform['label'],'info'=>$key==='ga4'?'Measurement ID for your Google Tag configuration and numeric Property ID for read-only reports.':($key==='gtm'?'Restricted page measurement; reviewed pages and separate opt-in required.':'IDs only for this catalog; no live advertising tags are loaded.'),'sort'=>count($rows),'fields'=>$fields];
}
return $rows;
