<?php
namespace App\AnalyticsPro\Http;

use App\AnalyticsPro\Services\GoogleTagPolicy;
use App\AnalyticsPro\Services\GoogleJourney;
use App\AnalyticsPro\Services\GooglePurchase;
use Illuminate\Http\Request;

final class GoogleTagController
{
    public function state(Request $request, GoogleTagPolicy $policy, GooglePurchase $purchase)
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
        $adsReason = $policy->adsReason($request, $config, $regionUS);
        $ads = $mayLoad && $adsReason === 'ready';
        $context = $mayLoad && $sitewide && $config['journeyEnabled']
            ? $purchase->contextRevision($request) : null;
        return response()->json([
            'configured'=>$config['configured'], 'enabled'=>$config['enabled'], 'eligible'=>$eligible,
            'pages'=>(object)$config['pages'], 'consent'=>$decision,
            'storageControls'=>$mayLoad && $policy->storageControlsAllowed($request, $config),
            'adsStorageChoice'=>$ads && $config['adsStorageChoice'],
            'relaxRdpOnConsent'=>$config['relaxRdpOnConsent'],
            'storageConsent'=>$mayLoad ? $policy->storageDecision($request, $config) : null,
            'container'=>$mayLoad ? $config['container'] : null,
            'directGoogle'=>$mayLoad && $config['directGoogle'], 'measurementId'=>$mayLoad ? $config['measurementId'] : null,
            'adsId'=>$ads ? $config['adsId'] : null,'adsLabel'=>$ads ? $config['adsLabel'] : null,
            'journeyEnabled'=>$mayLoad && $sitewide && $config['journeyEnabled'],
            'sitewide'=>$sitewide, 'worldwide'=>$worldwide, 'regionUS'=>$regionUS, 'optedOut'=>$optedOut,
            'mode'=>$worldwide ? 'worldwide' : ($sitewide ? 'us' : 'legacy'),
            'reason'=>!$config['enabled'] ? 'disabled' : ($optedOut ? 'opted-out' : (!$eligible ? ($sitewide ? 'us-region-unverified' : 'not-approved') : (!$mayLoad ? 'consent-required' : 'ready'))),
            'adsReason'=>$adsReason, 'adsSwitchEnabled'=>$config['adsSwitchEnabled'],
            'adsIdValid'=>$config['adsIdValid'], 'adsLabelValid'=>$config['adsLabelValid'], 'adsScope'=>$worldwide ? 'worldwide' : ($config['usSitewide'] ? 'us' : 'disabled'),
            'mayLoad'=>$mayLoad, 'csrf'=>$request->session()->token(), 'commerceDelivery'=>$ads, 'purchaseTransaction'=>null,
            'purchaseContextAvailable'=>$context !== null, 'purchaseContextRevision'=>$context,
            'serverTimeMs'=>(int) floor(microtime(true)*1000), 'adapterVersion'=>'1.8.1',
        ])->header('Cache-Control','private, no-store');
    }

    public function journey(Request $request, GoogleJourney $journey, GooglePurchase $purchase)
    {
        $data = $request->validate(['behavior_only'=>'sometimes|boolean','check_purchase_context'=>'sometimes|boolean','delivery_page'=>'sometimes|in:home,contact,other,checkout,success','delivery_owner'=>'nullable|regex:/\A[a-f0-9]{32}\z/','success_context'=>'nullable|string|max:4096','ack'=>'sometimes|array|max:100','ack.*'=>'uuid','purchase_transaction'=>'nullable|regex:/\A[a-f0-9]{64}\z/','destinations'=>'sometimes|array|max:2','destinations.*'=>'in:ga4,ads']);
        if (! $journey->allowed($request)) return response()->json(['allowed'=>false,'events'=>[],'purchase'=>null])->header('Cache-Control','private, no-store');
        try {
            if ($data['behavior_only'] ?? false) {
                $events = $journey->pending($request,$data['ack']??[]);
                $result = ['allowed'=>true,'events'=>$events];
                if ($data['check_purchase_context'] ?? false) $result['purchaseContextRevision'] = $purchase->contextRevision($request);
                return response()->json($result)->header('Cache-Control','private, no-store');
            }
            if (!empty($data['purchase_transaction'])) $purchase->acknowledge($request,$data['purchase_transaction'],$data['destinations']??[], $data['success_context']??null);
            $events = $journey->pending($request,$data['ack']??[]);
            $result = $purchase->inspect($request, $data['success_context']??null, true, $data['delivery_page']??null, $data['delivery_owner']??null);
            return response()->json(['allowed'=>true,'events'=>$events,'purchase'=>$result['purchase'],'purchaseReason'=>$result['reason']] + array_intersect_key($result, array_flip(['retryAfterMs','deliveryOwner','deliveryExpiresAt','deliveryProtection'])))->header('Cache-Control','private, no-store');
        } catch (\Throwable $e) {
            return response()->json(['allowed'=>true,'events'=>[],'purchase'=>null,'retry'=>true,'purchaseReason'=>'server-inspection-failed'],503)->header('Cache-Control','private, no-store');
        }
    }

    /** Independent purchase delivery and acknowledgment: no behavioral buffer or cache lock. */
    public function purchase(Request $request, GoogleJourney $journey, GooglePurchase $purchase)
    {
        $data = $request->validate(['ack_only'=>'sometimes|boolean','delivery_page'=>'sometimes|in:home,contact,other,checkout,success','delivery_owner'=>'nullable|regex:/\A[a-f0-9]{32}\z/','success_context'=>'nullable|string|max:4096','purchase_transaction'=>'nullable|regex:/\A[a-f0-9]{64}\z/','destinations'=>'sometimes|array|max:2','destinations.*'=>'in:ga4,ads']);
        if (! $journey->allowed($request)) return response()->json(['allowed'=>false,'purchase'=>null,'purchaseReason'=>'journey-disabled-or-opted-out'])->header('Cache-Control','private, no-store');
        try {
            if (!empty($data['purchase_transaction'])) $purchase->acknowledge($request,$data['purchase_transaction'],$data['destinations']??[], $data['success_context']??null);
            // An unloading document may acknowledge, but must not reserve another dispatch.
            if ($data['ack_only'] ?? false) return response()->json(['allowed'=>true,'purchase'=>null,'purchaseReason'=>'ack-only'])->header('Cache-Control','private, no-store');
            $result = $purchase->inspect($request, $data['success_context']??null, true, $data['delivery_page']??null, $data['delivery_owner']??null);
            return response()->json(['allowed'=>true,'purchase'=>$result['purchase'],'purchaseReason'=>$result['reason']] + array_intersect_key($result, array_flip(['retryAfterMs','deliveryOwner','deliveryExpiresAt','deliveryProtection'])))->header('Cache-Control','private, no-store');
        } catch (\Throwable $e) {
            try { logger()->warning('AnalyticsPro purchase endpoint failed', ['exception'=>get_class($e)]); } catch (\Throwable) {}
            return response()->json(['allowed'=>true,'purchase'=>null,'purchaseReason'=>'server-inspection-failed'],503)->header('Cache-Control','private, no-store');
        }
    }

    public function consent(Request $request, GoogleTagPolicy $policy)
    {
        if ($request->boolean('storage_preferences')) {
            $request->validate(['storage_preferences'=>'required|boolean','analytics'=>'required|boolean','ads'=>'required|boolean']);
            $config = $policy->configuration();
            abort_unless($policy->storageControlsAllowed($request, $config), 403);
            $analytics = $request->boolean('analytics');
            $ads = $request->boolean('ads') && $config['adsStorageChoice'] && $policy->adsReason($request, $config) === 'ready';
            $receipt = $policy->storageReceipt($config, $analytics, $ads);
            // Explicit preference only; no new visitor identifier, no session-write race with checkout polling.
            return response()->json(['storageConsent'=>['analytics'=>$analytics,'ads'=>$ads]])
                ->cookie($policy->storageCookieName(), $receipt, 90*1440, '/', null, true, true, false, 'lax')
                ->header('Cache-Control','private, no-store');
        }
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
