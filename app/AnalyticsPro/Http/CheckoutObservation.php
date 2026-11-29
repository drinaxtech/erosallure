<?php
namespace App\AnalyticsPro\Http;
use App\AnalyticsPro\Services\Commerce;
use App\AnalyticsPro\Services\Recorder;
use Closure;
use Illuminate\Http\Request;

final class CheckoutObservation
{
    public const ROUTES = [
        'shop.checkout.onepage.summary'=>'begin_checkout',
        'shop.erosallure.checkout.shipping'=>'add_shipping_info',
        'shop.checkout.onepage.shipping_methods.store'=>'add_shipping_info',
        'shop.checkout.onepage.payment_methods.store'=>'add_payment_info',
    ];
    public function handle(Request $request, Closure $next)
    {
        $response=$next($request);
        if ($response->getStatusCode() >= 200 && $response->getStatusCode()<300) {
            app(Recorder::class)->safe(function () use ($request,$response) {
                $event=self::ROUTES[$request->route()?->getName()] ?? null;
                $data=json_decode($response->getContent(),true);
                if ($event && is_array($data) && empty($data['redirect']) && empty($data['redirect_url']) && empty($data['data']['redirect_url'])) app(Commerce::class)->checkoutStep($event);
            });
        }
        return $response;
    }
}
