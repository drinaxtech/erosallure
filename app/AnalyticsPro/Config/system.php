<?php
$rows = [
    ['key'=>'analytics_pro','name'=>'Analytics Pro','info'=>'First-party analytics and tracking setup','sort'=>19],
    ['key'=>'analytics_pro.general','name'=>'General','info'=>'Tracking preferences','sort'=>1],
    ['key'=>'analytics_pro.general.settings','name'=>'Settings','info'=>'Automatic first-party aggregate counts; no shopper choice required in aggregate mode','sort'=>1,'fields'=>[
        ['name'=>'enabled','title'=>'Enable Analytics Pro','type'=>'boolean','default'=>0,'channel_based'=>true,'locale_based'=>false],
        ['name'=>'anonymous_page_views','title'=>'Automatic anonymous page views','info'=>'Daily storefront page-request counts only; no visitor identifiers, cookies or URLs are recorded by this counter.','type'=>'boolean','default'=>1,'channel_based'=>true,'locale_based'=>false],
        ['name'=>'anonymous_behavior','title'=>'Automatic anonymous e-commerce events','info'=>'Enabled by default. Counts events and product quantities in daily aggregates without retaining individual browsing records. Takes priority over legacy opt-in tracking.','type'=>'boolean','default'=>1,'channel_based'=>true,'locale_based'=>false],
        ['name'=>'internal_enabled','title'=>'Enable consented behavioral analytics','info'=>'Legacy detailed opt-in mode; used only when automatic anonymous e-commerce events is off. Leave disabled for automatic-only collection.','type'=>'boolean','default'=>0,'channel_based'=>true,'locale_based'=>false],
        ['name'=>'offline_purchase','title'=>'Count cash on delivery orders on placement in local reports','info'=>'Google purchase tracking requires a fully paid invoice.','type'=>'boolean','default'=>0,'channel_based'=>true,'locale_based'=>false],
        ['name'=>'retention_days','title'=>'Event retention days (7–90)','type'=>'number','default'=>30,'validation'=>'required|integer|min:7|max:90','channel_based'=>true,'locale_based'=>false],
        ['name'=>'dashboard','title'=>'Reports and provider credentials','type'=>'blade','path'=>'analytics-pro::configuration-link'],
    ]],
    ['key'=>'analytics_pro.integrations','name'=>'Integrations','info'=>'Provider IDs, Google measurement and read-only GA4 reporting','sort'=>2],
];
foreach (require __DIR__.'/platforms.php' as $key=>$platform) {
    $fields = [];
    foreach ($platform['fields'] as $name=>$title) {
        $rule = 'nullable|max:128';
        $fields[]=['name'=>$name,'title'=>$title,'type'=>'text','validation'=>$rule,'channel_based'=>true,'locale_based'=>false];
    }
    if ($key === 'gtm') {
        $fields[]=['name'=>'live_enabled','title'=>'Enable Google measurement','info'=>'Master Google measurement switch for GTM or direct Google mode.','type'=>'boolean','default'=>0,'channel_based'=>true,'locale_based'=>false];
        $fields[]=['name'=>'worldwide_sitewide','title'=>'Worldwide sitewide measurement (no separate popup)','info'=>'No page approval or country header required. Denied storage defaults and opt-out signals remain in force. Review applicable privacy requirements.','type'=>'boolean','default'=>1,'channel_based'=>true,'locale_based'=>false];
        $fields[]=['name'=>'us_sitewide','title'=>'US sitewide measurement (no separate opt-in prompt)','info'=>'Use only after reviewing US privacy obligations and trusted edge country detection. Used only when worldwide measurement is off.','type'=>'boolean','default'=>0,'channel_based'=>true,'locale_based'=>false];
        $fields[]=['name'=>'direct_google','title'=>'Direct Google tag (instead of GTM)','info'=>'Uses the GA4 Measurement ID. Avoids installing both GTM and the direct tag. Sitewide mode only.','type'=>'boolean','default'=>0,'channel_based'=>true,'locale_based'=>false];
        $fields[]=['name'=>'journey_enabled','title'=>'Enable Google journey and purchase delivery','info'=>'Requires approved sitewide measurement. Sends event names, generic item and eligible order total/currency with opaque purchase ID, not actual product or customer information. Review Google policies and privacy requirements before enabling.','type'=>'boolean','default'=>0,'channel_based'=>true,'locale_based'=>false];
        $fields[]=['name'=>'storage_consent_controls','title'=>'Offer optional measurement storage preferences','info'=>'Direct Google mode only. Off preserves cookieless measurement. If on, shoppers can explicitly allow analytics cookies or keep storage denied. No automatic consent by country.','type'=>'boolean','default'=>0,'channel_based'=>true,'locale_based'=>false];
        $fields[]=['name'=>'ads_storage_choice','title'=>'Offer optional advertising measurement storage choice','info'=>'Off by default. Requires storage preferences and enabled Ads conversion. Enable only after reviewing sensitive-category rules, privacy policy and applicable law. No personalized advertising or enhanced conversions.','type'=>'boolean','default'=>0,'channel_based'=>true,'locale_based'=>false];
        $fields[]=['name'=>'relax_rdp_on_consent','title'=>'Allow RDP to be disabled after explicit Ads storage opt-in','info'=>'Off by default. Only enable following a documented privacy review confirming restricted data processing is not required for these visitors. Never changes ad_user_data or ad_personalization consent.','type'=>'boolean','default'=>0,'channel_based'=>true,'locale_based'=>false];
        $fields[]=['name'=>'reviewed_home','title'=>'Legacy mode: approve homepage','info'=>'Enable only after confirming this page and container are permitted for non-advertising analytics; disable if the page reveals sensitive activity.','type'=>'boolean','default'=>0,'channel_based'=>true,'locale_based'=>false];
        $fields[]=['name'=>'reviewed_contact','title'=>'Legacy mode: approve contact page','info'=>'Enable only after privacy review. Do not configure form or user-data collection in GTM.','type'=>'boolean','default'=>0,'channel_based'=>true,'locale_based'=>false];
    }
    if ($key === 'google_ads') {
        $fields[]=['name'=>'standard_purchase_enabled','title'=>'Enable standard Ads purchase conversion','info'=>'Requires enabled journey delivery and sitewide measurement. Worldwide mode needs no country header; US-only mode requires verified US region. Only enable where permitted. No enhanced conversions or real product IDs; eligible order value, currency and opaque transaction ID are used.','type'=>'boolean','default'=>0,'channel_based'=>true,'locale_based'=>false];
    }
    $fields[]=['name'=>'credentials','title'=>'Secure credentials and status','type'=>'blade','path'=>'analytics-pro::configuration-link'];
    $rows[]=['key'=>'analytics_pro.integrations.'.$key,'name'=>$platform['label'],'info'=>$key==='ga4'?'Measurement ID for direct Google measurement and numeric Property ID for read-only reports.':($key==='gtm'?'Worldwide, US-only or legacy public-page mode. Worldwide takes precedence.':($key==='google_ads'?'Optional standard purchase conversion in worldwide or US-only mode; no enhanced conversions.':'IDs only; no live social advertising tags are loaded.')),'sort'=>count($rows),'fields'=>$fields];
}
return $rows;
