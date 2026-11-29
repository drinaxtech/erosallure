<?php
$rows = [
    ['key'=>'analytics_pro','name'=>'Analytics Pro','info'=>'First-party analytics and tracking setup','sort'=>19],
    ['key'=>'analytics_pro.general','name'=>'General','info'=>'Tracking preferences','sort'=>1],
    ['key'=>'analytics_pro.general.settings','name'=>'Settings','info'=>'Anonymous page counts are independent of optional behavioral analytics','sort'=>1,'fields'=>[
        ['name'=>'enabled','title'=>'Enable Analytics Pro','type'=>'boolean','default'=>0,'channel_based'=>true,'locale_based'=>false],
        ['name'=>'anonymous_page_views','title'=>'Automatic anonymous page views','info'=>'Daily storefront page-request counts only; no visitor identifiers, cookies or URLs are recorded by this counter.','type'=>'boolean','default'=>1,'channel_based'=>true,'locale_based'=>false],
        ['name'=>'internal_enabled','title'=>'Enable consented behavioral analytics','info'=>'Turn off for anonymous page counts only and to hide optional Analytics Pro consent controls. Detailed product and cart tracking requires opt-in.','type'=>'boolean','default'=>0,'channel_based'=>true,'locale_based'=>false],
        ['name'=>'offline_purchase','title'=>'Count cash on delivery orders as purchases on placement','type'=>'boolean','default'=>0,'channel_based'=>true,'locale_based'=>false],
        ['name'=>'retention_days','title'=>'Event retention days (7–90)','type'=>'number','default'=>30,'validation'=>'required|integer|min:7|max:90','channel_based'=>true,'locale_based'=>false],
        ['name'=>'dashboard','title'=>'Reports and provider credentials','type'=>'blade','path'=>'analytics-pro::configuration-link'],
    ]],
    ['key'=>'analytics_pro.integrations','name'=>'Integrations','info'=>'Provider IDs and read-only GA4 reporting; storefront event delivery blocked','sort'=>2],
];
foreach (require __DIR__.'/platforms.php' as $key=>$platform) {
    $fields = [];
    foreach ($platform['fields'] as $name=>$title) {
        // Bagisto forwards validation strings to VeeValidate. Keep browser-compatible
        // rules here; strict Laravel-only ID patterns run before configuration is saved.
        $rule = 'nullable|max:128';
        $fields[]=['name'=>$name,'title'=>$title,'type'=>'text','validation'=>$rule,'channel_based'=>true,'locale_based'=>false];
    }
    $fields[]=['name'=>'credentials','title'=>'Secure credentials and status','type'=>'blade','path'=>'analytics-pro::configuration-link'];
    $rows[]=['key'=>'analytics_pro.integrations.'.$key,'name'=>$platform['label'],'info'=>$key==='ga4'?'Measurement ID and numeric Property ID. Read-only reports available from the dashboard.':'IDs only for this catalog; no live storefront tags are loaded.','sort'=>count($rows),'fields'=>$fields];
}
return $rows;
