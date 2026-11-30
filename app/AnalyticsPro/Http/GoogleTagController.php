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
        return response()->json([
            'configured'=>$config['configured'], 'enabled'=>$config['enabled'], 'eligible'=>$eligible,
            'pages'=>(object)$config['pages'], 'consent'=>$decision,
            'container'=>$eligible && $decision === true ? $config['container'] : null,
            'csrf'=>$request->session()->token(), 'commerceDelivery'=>false,
        ])->header('Cache-Control','private, no-store');
    }

    public function consent(Request $request, GoogleTagPolicy $policy)
    {
        $data = $request->validate(['analytics'=>'required|boolean','page'=>'required|in:home,contact']);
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
