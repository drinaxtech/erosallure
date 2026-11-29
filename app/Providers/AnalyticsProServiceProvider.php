<?php
namespace App\Providers;

use App\AnalyticsPro\Http\CheckoutObservation;
use App\AnalyticsPro\Jobs\RecordSale;
use App\AnalyticsPro\Services\Commerce;
use App\AnalyticsPro\Services\Recorder;
use App\AnalyticsPro\Services\Settings;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

final class AnalyticsProServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(Commerce::class);
        $this->app->scoped(Settings::class);
        // Global outer middleware sees successful responses even when Bagisto's FPC serves them.
        // Works when the HTTP kernel has already been resolved as well as when resolved later.
        $this->callAfterResolving(\Illuminate\Contracts\Http\Kernel::class, static function ($kernel) {
            if ($kernel instanceof \Illuminate\Foundation\Http\Kernel) {
                $kernel->prependMiddleware(\App\AnalyticsPro\Http\AnonymousPageView::class);
            }
        });
    }
    public function boot(): void
    {
        $this->loadViewsFrom(resource_path('views/analytics-pro'),'analytics-pro');
        $this->loadRoutesFrom(app_path('AnalyticsPro/Config/routes.php'));
        $this->mergeRows('core',require app_path('AnalyticsPro/Config/system.php'));
        Event::listen('core.configuration.save.before', static function () {
            $rules = [];
            foreach (require app_path('AnalyticsPro/Config/platforms.php') as $provider => $platform) {
                foreach ($platform['fields'] as $name => $title) {
                    $key = 'analytics_pro.integrations.'.$provider.'.'.$name;
                    if (! request()->has($key)) continue;
                    $rule = ['nullable', 'string', 'max:128'];
                    $pattern = match ($name) {
                        'container_id' => '/^GTM-[A-Z0-9]+$/D',
                        'measurement_id' => '/^G-[A-Z0-9]+$/D',
                        'conversion_id' => '/^AW-[0-9]+$/D',
                        'property_id' => '/^[0-9]+$/D',
                        default => null,
                    };
                    if ($pattern !== null) $rule[] = 'regex:'.$pattern;
                    $rules[$key] = $rule;
                }
            }
            if ($rules) request()->validate($rules);
        });
        $this->mergeRows('menu.admin',[
            ['key'=>'marketing.analytics_pro','name'=>'Analytics Pro','route'=>'admin.marketing.analytics_pro.index','sort'=>20,'icon'=>''],
        ]);
        $this->mergeRows('acl',[
            ['key'=>'marketing.analytics_pro','name'=>'Analytics Pro','route'=>['admin.marketing.analytics_pro.index','admin.marketing.analytics_pro.google_report'],'sort'=>20],
            ['key'=>'marketing.analytics_pro.credentials','name'=>'Manage analytics credentials','route'=>'admin.marketing.analytics_pro.credentials','sort'=>1],
        ]);
        // Cache-safe static bootstrap and public context markers. No cookies, secrets or orders in cached HTML.
        foreach ([
            'bagisto.shop.layout.body.after'=>'bootstrap',
            'bagisto.shop.products.view.before'=>'product-marker',
            'bagisto.shop.components.products.card.image.before'=>'card-marker',
            'bagisto.shop.categories.view.banner_path.before'=>'category-marker',
            'bagisto.shop.checkout.mini-cart.drawer.header.before'=>'mini-cart-marker',
        ] as $hook=>$template) {
            Event::listen($hook,function($manager) use ($template) { $manager->addTemplate('analytics-pro::'.$template); });
        }
        foreach ([
            'checkout.cart.add.before'=>'beforeAdd','checkout.cart.add.after'=>'afterAdd',
            'checkout.cart.delete.before'=>'beforeRemove','checkout.cart.delete.after'=>'afterRemove',
            'checkout.cart.update.before'=>'beforeUpdate','checkout.cart.update.after'=>'afterUpdate',
            'customer.wishlist.create.after'=>'wishlist',
            'customer.wishlist.update.after'=>'wishlist',
        ] as $hook=>$method) {
            Event::listen($hook,function($payload=null) use ($method) {
                app(Recorder::class)->safe(fn()=>app(Commerce::class)->{$method}($payload));
            });
        }
        // Route middleware executes only for the named checkout endpoints.
        Event::listen(RouteMatched::class,function(RouteMatched $event) {
            if (isset(CheckoutObservation::ROUTES[$event->route->getName()]) && ! in_array(CheckoutObservation::class, $event->route->middleware(), true)) $event->route->middleware(CheckoutObservation::class);
        });
        Event::listen('checkout.order.save.after',fn($order)=>app(Recorder::class)->safe(fn()=>self::scheduleSale('order',(int)$order->id,$order->channel?->code)));
        Event::listen('sales.invoice.save.after',fn($invoice)=>app(Recorder::class)->safe(fn()=>self::scheduleSale('order',(int)$invoice->order_id,$invoice->order?->channel?->code)));
        Event::listen('sales.refund.save.after',fn($refund)=>app(Recorder::class)->safe(fn()=>self::scheduleSale('refund',(int)$refund->id,$refund->order?->channel?->code)));
        // Success-page reconciliation uses only the already-authorized order view context.
        Event::listen('bagisto.shop.checkout.success.image.before',function($manager) { $manager->addTemplate('analytics-pro::success'); });
        if ($this->app->runningInConsole()) $this->commands([\App\AnalyticsPro\Services\Maintain::class]);
    }
    private function mergeRows(string $key,array $rows): void
    {
        $newKeys=array_column($rows,'key');
        config([$key=>array_merge(array_values(array_filter(config($key,[]),fn($row)=>!in_array($row['key']??null,$newKeys,true))),$rows)]);
    }
    public static function scheduleSale(string $kind,int $id,?string $channel): void
    {
        app(Recorder::class)->safe(function() use ($kind,$id,$channel) {
            if (! $channel || ! app(Settings::class)->enabled($channel)) return;
            $dispatch=function() use ($kind,$id) {
                app(Recorder::class)->safe(function() use ($kind,$id) {
                    RecordSale::dispatch($kind,$id)->onQueue('analytics-pro');
                });
            };
            if (DB::transactionLevel()>0) DB::afterCommit($dispatch); else $dispatch();
        });
    }
}
