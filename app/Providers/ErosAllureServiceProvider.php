<?php

namespace App\Providers;

use App\ErosAllure;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Webkul\Admin\DataGrids\Catalog\ProductDataGrid;
use Webkul\Admin\DataGrids\Sales\OrderDataGrid;
use Webkul\Admin\Http\Requests\ProductForm;
use Webkul\Product\Helpers\SEO;
use Webkul\Shop\Http\Controllers\SitemapController;
use Webkul\Shop\Http\Requests\CartAddressRequest;

class ErosAllureServiceProvider extends ServiceProvider
{
    /**
     * Extend Bagisto's existing services without replacing framework files.
     */
    public function register(): void
    {
        $this->app['config']->set('app.name', 'ErosAllure');
        $this->app['config']->set('app.default_country', 'US');

        $this->callAfterResolving('translation.loader', function ($loader) {
            $loader->addPath(resource_path('erosallure/lang'));
        });

        $this->app->bind(ProductForm::class, ErosAllure\ProductForm::class);
        $this->app->bind(ProductDataGrid::class, ErosAllure\ProductDataGrid::class);
        $this->app->bind(OrderDataGrid::class, ErosAllure\OrderDataGrid::class);
        $this->app->bind(SEO::class, ErosAllure\ProductSEO::class);
        $this->app->bind(CartAddressRequest::class, ErosAllure\CartAddressRequest::class);
        $this->app->bind(SitemapController::class, ErosAllure\SitemapController::class);
    }

    /**
     * Attach private sourcing controls to existing Bagisto view and order events.
     */
    public function boot(): void
    {
        $this->loadRoutesFrom(base_path('routes/erosallure.php'));
        $this->loadRoutesFrom(base_path('routes/erosallure-import.php'));
        $this->app['config']->set('menu.admin', array_merge(array_values(array_filter(config('menu.admin', []), fn ($item) => $item['key'] !== 'catalog.aliexpress')), [[
            'key' => 'catalog.aliexpress', 'name' => 'erosallure-import.title',
            'route' => 'admin.catalog.aliexpress.index', 'sort' => 5, 'icon' => '',
        ]]));
        $this->app['config']->set('acl', array_merge(array_values(array_filter(config('acl', []), fn ($item) => ! in_array($item['key'], ['catalog.aliexpress', 'catalog.aliexpress.settings'], true))), require base_path('config/erosallure-import-acl.php')));

        Event::listen('checkout.order.save.after', [ErosAllure\SupplierRepository::class, 'snapshot']);
        Event::listen('checkout.order.save.before', [ErosAllure\Delivery::class, 'validate']);
        Event::listen('catalog.product.update.after', [ErosAllure\SupplierRepository::class, 'saveVariantLinks']);

        Event::listen('bagisto.admin.catalog.product.edit.form.after', function ($manager) {
            $manager->addTemplate('erosallure.admin.supplier-field');
        });

        Event::listen('bagisto.admin.sales.order.list.after', function ($manager) {
            $manager->addTemplate('erosallure.admin.order-sources');
        });

        Event::listen('bagisto.shop.products.view.buy_now.before', function ($manager) {
            $manager->addTemplate('erosallure.storefront.continue-checkout');
        });
    }
}
