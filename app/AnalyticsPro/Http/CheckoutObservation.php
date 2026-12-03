<?php
namespace App\AnalyticsPro\Http;
use App\AnalyticsPro\Services\Commerce;
use App\AnalyticsPro\Services\GoogleJourney;
use App\AnalyticsPro\Services\GooglePurchase;
use App\AnalyticsPro\Services\Recorder;
use App\AnalyticsPro\Services\Settings;
use Closure;
use Illuminate\Http\Request;
use Webkul\Checkout\Facades\Cart;

final class CheckoutObservation
{
    public const ROUTES = [
        'shop.checkout.onepage.orders.store'=>'placement',
        'paypal.smart_button.capture_order'=>'placement',
        'paypal.standard.success'=>'placement',
        'shop.checkout.onepage.index'=>'begin_checkout',
        'shop.checkout.onepage.success'=>'purchase_context',
        'shop.checkout.onepage.summary'=>'begin_checkout',
        'shop.erosallure.checkout.proceed'=>'automatic',
        'shop.erosallure.checkout.shipping'=>'add_shipping_info',
        'shop.checkout.onepage.shipping_methods.store'=>'add_shipping_info',
        'shop.checkout.onepage.payment_methods.store'=>'add_payment_info',
    ];

    public static function steps(string $route, array $data, bool $shipping, bool $payment): array
    {
        if (!empty($data['redirect']) || !empty($data['redirect_url']) || !empty($data['data']['redirect_url'])) return [];
        $step = $data['step'] ?? null;
        return match ($route) {
            'shop.checkout.onepage.summary'=>['begin_checkout'],
            'shop.erosallure.checkout.proceed'=>array_values(array_filter([
                $shipping && in_array($step,['payment','review'],true) ? 'add_shipping_info' : null,
                $payment && $step === 'review' ? 'add_payment_info' : null,
            ])),
            'shop.erosallure.checkout.shipping'=>array_values(array_filter([$shipping ? 'add_shipping_info' : null,$payment && $step === 'review' ? 'add_payment_info' : null])),
            'shop.checkout.onepage.shipping_methods.store'=>$shipping ? ['add_shipping_info'] : [],
            'shop.checkout.onepage.payment_methods.store'=>$payment ? ['add_payment_info'] : [],
            default=>[],
        };
    }

    public static function placementConfirmed(string $route, int $status, array $data, ?string $location, string $successUrl): bool
    {
        return match ($route) {
            'shop.checkout.onepage.orders.store' => $status >= 200 && $status < 300 && ($data['redirect'] ?? false) === true && ($data['redirect_url'] ?? null) === $successUrl,
            'paypal.smart_button.capture_order' => $status >= 200 && $status < 300 && ($data['success'] ?? false) === true,
            'paypal.standard.success' => $status >= 300 && $status < 400 && $location === $successUrl,
            default => false,
        };
    }

    public function handle(Request $request, Closure $next)
    {
        $response=$next($request);
        $route=$request->route()?->getName();
        if (in_array($route, GooglePurchase::PLACEMENT_ROUTES, true)) {
            app(Recorder::class)->safe(function () use ($request,$response,$route) {
                $data = json_decode((string) $response->getContent(), true);
                if (!self::placementConfirmed($route, $response->getStatusCode(), is_array($data) ? $data : [], $response->headers->get('Location'), route('shop.checkout.onepage.success'))) return;
                if (!in_array('order_id', (array) $request->session()->get('_flash.new', []), true)) return;
                $id = (int) $request->session()->get('order_id');
                if ($id > 0 && $order = \Webkul\Sales\Models\Order::query()->with('channel')->find($id)) {
                    app(GooglePurchase::class)->rememberPlacement($request, $order);
                }
            });
            return $response;
        }
        if ($response->getStatusCode() >= 200 && $response->getStatusCode()<300) {
            app(Recorder::class)->safe(function () use ($request,$response) {
                $route=$request->route()?->getName();
                if (! isset(self::ROUTES[$route])) return;
                $settings=app(Settings::class);
                if ($route==='shop.checkout.onepage.success') {
                    // The controller authorizes the order using server-side flash session state.
                    // Do not rely exclusively on the theme render hook or client-provided IDs.
                    if (str_starts_with((string) $response->headers->get('Content-Type'),'text/html')) {
                        $id = (int) $request->session()->get('order_id');
                        if ($id > 0 && $order = \Webkul\Sales\Models\Order::query()->with('channel')->find($id)) {
                            app(\App\AnalyticsPro\Services\GooglePurchase::class)->remember($request, $order);
                        }
                    }
                    return;
                }
                if ($route==='shop.checkout.onepage.index') {
                    // AnonymousPageView already records the first-party count; only bridge to Google here.
                    if ($settings->automaticBehavior() && str_starts_with((string) $response->headers->get('Content-Type'),'text/html')) {
                        $cart = Cart::getCart();
                        if ($cart) {
                            $snapshot = app(Commerce::class)->snapshot($cart);
                            ksort($snapshot,SORT_NUMERIC);
                            $items = array_values($snapshot);
                            $checkoutKey = (string)$cart->id.'|'.hash('sha256',json_encode($snapshot,JSON_THROW_ON_ERROR));
                            app(GoogleJourney::class)->enqueue('begin_checkout', $items, $cart->cart_currency_code, Commerce::value($items), [], $checkoutKey);
                        }
                    }
                    return;
                }
                $data=json_decode($response->getContent(),true);
                if (!is_array($data)) return;
                $cart=Cart::getCart();
                if (!$cart) return;
                $shipping=(bool) $cart->shipping_method && (bool) $cart->shipping_address && $cart->haveStockableItems();
                if ($route === 'shop.erosallure.checkout.proceed') $shipping = $shipping && $cart->shipping_method === 'free_free';
                $payment=(bool) $cart->payment?->method;
                foreach (self::steps($route,$data,$shipping,$payment) as $event) app(Commerce::class)->checkoutStep($event);
            });
        }
        return $response;
    }
}
