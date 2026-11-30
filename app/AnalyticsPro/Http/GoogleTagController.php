<?php
namespace App\AnalyticsPro\Http;

use App\AnalyticsPro\Services\GoogleTagPolicy;
use App\AnalyticsPro\Services\GoogleJourney;
use App\AnalyticsPro\Services\GooglePurchase;
use Illuminate\Http\Request;

final class GoogleTagController
{
    public function state(Request $request, GoogleTagPolicy $policy)
    {
        $config = $policy->configuration();
        $page = $request->query('page');
        $eligible = is_string($page) && isset($config['pages'][$page]);
        $decision = $policy->decision($request->session(), $config['container']);
        $worldwide = $config['worldwideSitewide'];
        $sitewide = $worldwide || $config['usSitewide'];
        $regionUS = $sitewide && $policy->usRegion($request);
        $optedOut = $policy->optOut($request);
        if ($sitewide) $eligible = $config['enabled'] && ($worldwide || $regionUS) && ! $optedOut;
        $mayLoad = $config['enabled'] && $eligible && ! $optedOut && ($sitewide || $decision === true);
        $ads = $mayLoad && $sitewide && $regionUS && $config['usSitewide'] && $config['adsEnabled'] && $config['journeyEnabled'];
        $context = $mayLoad && $sitewide && $config['journeyEnabled']
            ? $request->session()->get('analytics_pro.google_purchase.'.app(\App\AnalyticsPro\Services\Settings::class)->channel()) : null;
        return response()->json([
            'configured'=>$config['configured'], 'enabled'=>$config['enabled'], 'eligible'=>$eligible,
            'pages'=>(object)$config['pages'], 'consent'=>$decision,
            'container'=>$mayLoad ? $config['container'] : null,
            'directGoogle'=>$mayLoad && $config['directGoogle'], 'measurementId'=>$mayLoad ? $config['measurementId'] : null,
            'adsId'=>$ads ? $config['adsId'] : null,'adsLabel'=>$ads ? $config['adsLabel'] : null,
            'journeyEnabled'=>$mayLoad && $sitewide && $config['journeyEnabled'],
            'sitewide'=>$sitewide, 'worldwide'=>$worldwide, 'regionUS'=>$regionUS, 'optedOut'=>$optedOut,
            'mode'=>$worldwide ? 'worldwide' : ($sitewide ? 'us' : 'legacy'),
            'reason'=>!$config['enabled'] ? 'disabled' : ($optedOut ? 'opted-out' : (!$eligible ? ($sitewide ? 'us-region-unverified' : 'not-approved') : (!$mayLoad ? 'consent-required' : 'ready'))),
            'adsReason'=>!$config['adsEnabled'] ? 'ads-disabled-or-invalid-id-label' : (!$config['usSitewide'] ? 'us-mode-disabled' : (!$regionUS ? 'us-region-unverified' : (!$mayLoad || !$config['journeyEnabled'] ? 'journey-not-authorized' : 'ready'))),
            'mayLoad'=>$mayLoad, 'csrf'=>$request->session()->token(), 'commerceDelivery'=>$ads, 'purchaseTransaction'=>null,
            'purchaseContextAvailable'=>is_array($context) && ($context['expires']??0)>time() && is_int($context['id']??null) && $context['id']>0,
        ])->header('Cache-Control','private, no-store');
    }

    public function journey(Request $request, GoogleJourney $journey, GooglePurchase $purchase)
    {
        $data = $request->validate(['behavior_only'=>'sometimes|boolean','success_context'=>'nullable|string|max:4096','ack'=>'sometimes|array|max:100','ack.*'=>'uuid','purchase_transaction'=>'nullable|regex:/\A[a-f0-9]{64}\z/','destinations'=>'sometimes|array|max:2','destinations.*'=>'in:ga4,ads']);
        if (! $journey->allowed($request)) return response()->json(['allowed'=>false,'events'=>[],'purchase'=>null])->header('Cache-Control','private, no-store');
        try {
            if ($data['behavior_only'] ?? false) {
                return response()->json(['allowed'=>true,'events'=>$journey->pending($request,$data['ack']??[])])->header('Cache-Control','private, no-store');
            }
            if (!empty($data['purchase_transaction'])) $purchase->acknowledge($request,$data['purchase_transaction'],$data['destinations']??[], $data['success_context']??null);
            $events = $journey->pending($request,$data['ack']??[]);
            $result = $purchase->inspect($request, $data['success_context']??null);
            return response()->json(['allowed'=>true,'events'=>$events,'purchase'=>$result['purchase'],'purchaseReason'=>$result['reason']])->header('Cache-Control','private, no-store');
        } catch (\Throwable $e) {
            return response()->json(['allowed'=>true,'events'=>[],'purchase'=>null,'retry'=>true,'purchaseReason'=>'server-inspection-failed'],503)->header('Cache-Control','private, no-store');
        }
    }

    /** Independent purchase delivery and acknowledgment: no behavioral buffer or cache lock. */
    public function purchase(Request $request, GoogleJourney $journey, GooglePurchase $purchase)
    {
        $data = $request->validate(['success_context'=>'nullable|string|max:4096','purchase_transaction'=>'nullable|regex:/\A[a-f0-9]{64}\z/','destinations'=>'sometimes|array|max:2','destinations.*'=>'in:ga4,ads']);
        if (! $journey->allowed($request)) return response()->json(['allowed'=>false,'purchase'=>null,'purchaseReason'=>'journey-disabled-or-opted-out'])->header('Cache-Control','private, no-store');
        try {
            if (!empty($data['purchase_transaction'])) $purchase->acknowledge($request,$data['purchase_transaction'],$data['destinations']??[], $data['success_context']??null);
            $result = $purchase->inspect($request, $data['success_context']??null);
            return response()->json(['allowed'=>true,'purchase'=>$result['purchase'],'purchaseReason'=>$result['reason']])->header('Cache-Control','private, no-store');
        } catch (\Throwable $e) {
            try { logger()->warning('AnalyticsPro purchase endpoint failed', ['exception'=>get_class($e)]); } catch (\Throwable) {}
            return response()->json(['allowed'=>true,'purchase'=>null,'purchaseReason'=>'server-inspection-failed'],503)->header('Cache-Control','private, no-store');
        }
    }

    public function consent(Request $request, GoogleTagPolicy $policy)
    {
        $data = $request->validate(['analytics'=>'required|boolean','page'=>'required|in:home,contact,other,success']);
        $config = $policy->configuration();
        $granted = $request->boolean('analytics');
        if ($granted) abort_unless(isset($config['pages'][$data['page']]), 403);
        $request->session()->put($policy->receiptKey(), [
            'granted'=>$granted, 'container'=>$config['container'], 'expires'=>time()+90*86400,
        ]);
        return response()->json(['consent'=>$granted])->header('Cache-Control','private, no-store');
    }
}
