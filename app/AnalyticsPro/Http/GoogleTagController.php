<?php
namespace App\AnalyticsPro\Http;

use App\AnalyticsPro\Services\GoogleTagPolicy;
use Illuminate\Http\Request;

final class GoogleTagController
{
    public function state(Request $request, GoogleTagPolicy $policy)
    {
        $config = $policy->configuration();
        $page = $request->query('page');
        $eligible = is_string($page) && isset($config['pages'][$page]);
        $decision = $policy->decision($request->session(), $config['container']);
        $sitewide = $config['usSitewide'];
        $regionUS = $sitewide && $policy->usRegion($request);
        $optedOut = $policy->optOut($request);
        if ($sitewide) $eligible = $config['enabled'] && $regionUS && ! $optedOut;
        $mayLoad = $config['enabled'] && $eligible && ! $optedOut && ($sitewide || $decision === true);
        $purchase = null;
        if ($mayLoad && $sitewide) {
            try { $purchase = app(\App\AnalyticsPro\Services\GooglePurchase::class)->pending($request); } catch (\Throwable) {}
        }
        return response()->json([
            'configured'=>$config['configured'], 'enabled'=>$config['enabled'], 'eligible'=>$eligible,
            'pages'=>(object)$config['pages'], 'consent'=>$decision,
            'container'=>$mayLoad ? $config['container'] : null,
            'sitewide'=>$sitewide, 'regionUS'=>$regionUS, 'optedOut'=>$optedOut,
            'mayLoad'=>$mayLoad,
            'csrf'=>$request->session()->token(), 'commerceDelivery'=>$purchase !== null,
            'purchaseTransaction'=>$purchase,
        ])->header('Cache-Control','private, no-store');
    }

    public function consent(Request $request, GoogleTagPolicy $policy)
    {
        $data = $request->validate(['analytics'=>'required|boolean','page'=>'required|in:home,contact,other,success']);
        $config = $policy->configuration();
        $granted = $request->boolean('analytics');
        // Revocation must remain possible even when configuration has since been disabled.
        if ($granted) abort_unless(isset($config['pages'][$data['page']]), 403);
        $request->session()->put($policy->receiptKey(), [
            'granted'=>$granted, 'container'=>$config['container'], 'expires'=>time()+90*86400,
        ]);
        return response()->json(['consent'=>$granted])->header('Cache-Control','private, no-store');
    }
}
