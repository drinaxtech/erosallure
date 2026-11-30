<?php
namespace App\AnalyticsPro\Http;

use Closure;
use Illuminate\Http\Request;

/** Analytics background requests must not consume Bagisto's checkout-success flash. */
final class PreserveCheckoutFlash
{
    public function handle(Request $request, Closure $next)
    {
        try {
            return $next($request);
        } finally {
            if ($request->hasSession()) {
                $session = $request->session();
                if (in_array('order_id', (array) $session->get('_flash.old', []), true) && (int) $session->get('order_id') > 0) {
                    $session->keep(['order_id']);
                }
            }
        }
    }
}
