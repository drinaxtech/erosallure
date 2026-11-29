<?php
$rows = [
    ['key'=>'analytics_pro','name'=>'Analytics Pro','info'=>'First-party analytics and tracking setup','sort'=>19],
    ['key'=>'analytics_pro.general','name'=>'General','info'=>'Tracking preferences','sort'=>1],
    ['key'=>'analytics_pro.general.settings','name'=>'Settings','info'=>'Disabled until configured','sort'=>1,'fields'=>[
        ['name'=>'enabled','title'=>'Enable Analytics Pro','type'=>'boolean','default'=>0,'channel_based'=>true,'locale_based'=>false],
        ['name'=>'internal_enabled','title'=>'Enable consented behavioral analytics','type'=>'boolean','default'=>0,'channel_based'=>true,'locale_based'=>false],
        ['name'=>'offline_purchase','title'=>'Count cash on delivery orders as purchases on placement','type'=>'boolean','default'=>0,'channel_based'=>true,'locale_based'=>false],
        ['name'=>'retention_days','title'=>'Event retention days (7–90)','type'=>'number','default'=>30,'validation'=>'required|integer|min:7|max:90','channel_based'=>true,'locale_based'=>false],
        ['name'=>'dashboard','title'=>'Reports and provider credentials','type'=>'blade','path'=>'analytics-pro::configuration-link'],
    ]],
    ['key'=>'analytics_pro.integrations','name'=>'Integrations','info'=>'Configuration only — external transmission locked for this catalog','sort'=>2],
];
foreach (require __DIR__.'/platforms.php' as $key=>$platform) {
    $fields = [];
    foreach ($platform['fields'] as $name=>$title) {
        $rule = match ($name) {
            'container_id'=>'nullable|regex:/^GTM-[A-Z0-9]+$/',
            'measurement_id'=>'nullable|regex:/^G-[A-Z0-9]+$/',
            'conversion_id'=>'nullable|regex:/^AW-[0-9]+$/',
            default=>'nullable|string|max:128',
        };
        $fields[]=['name'=>$name,'title'=>$title,'type'=>'text','validation'=>$rule,'channel_based'=>true,'locale_based'=>false];
    }
    $fields[]=['name'=>'credentials','title'=>'Secure credentials and status','type'=>'blade','path'=>'analytics-pro::configuration-link'];
    $rows[]=['key'=>'analytics_pro.integrations.'.$key,'name'=>$platform['label'],'info'=>'IDs only; no external scripts are loaded.','sort'=>count($rows),'fields'=>$fields];
}
return $rows;
