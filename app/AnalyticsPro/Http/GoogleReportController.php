<?php

namespace App\AnalyticsPro\Http;

use App\AnalyticsPro\Integrations\Ga4Reports;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

final class GoogleReportController
{
    public function report(Request $request, Ga4Reports $reports)
    {
        abort_unless(bouncer()->hasPermission('marketing.analytics_pro'), 403);
        $data = Validator::make($request->only(['channel','days']), [
            'channel'=>'required|exists:channels,code',
            'days'=>'required|in:7,30,90',
        ])->validate();
        $channel = $data['channel'];
        $days = (int) $data['days'];
        $property = (string) core()->getConfigData('analytics_pro.integrations.ga4.property_id', $channel);
        $result = null;
        $error = null;
        try {
            if (! $reports->available()) {
                $error = 'Configure the read-only Google service account file on the server.';
            } elseif (! Ga4Reports::validProperty($property)) {
                $error = 'Save a valid numeric GA4 Property ID in Configure → Analytics Pro → Integrations.';
            } else {
                $result = $reports->report($property, $days);
            }
        } catch (\Throwable $e) {
            // Do not return or log request URLs, provider bodies, access tokens or exception text.
            $error = 'Google could not return the report. Check the Analytics Data API, service account key, property access and server connectivity.';
        }
        return response()->view('analytics-pro::google-report', compact('channel','days','property','result','error'))
            ->header('Cache-Control', 'private, no-store');
    }
}
