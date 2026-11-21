<?php

namespace App\Providers;

use App\ErosAllure;
use App\Console\Commands\ErosAllureFetchCatalogImages;
use App\Console\Commands\ErosAllureActivateVerifiedVariants;
use App\Console\Commands\ErosAllureRepairCatalogVariants;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Webkul\Admin\DataGrids\Catalog\ProductDataGrid;
use Webkul\Admin\DataGrids\Sales\OrderDataGrid;
use Webkul\Admin\Http\Requests\ProductForm;
use Webkul\FPC\CacheProfiles\FullPageCacheProfile;
use Webkul\Installer\Database\Seeders\DatabaseSeeder;
use Webkul\Product\Helpers\SEO;
use Webkul\Product\Repositories\ProductRepository;
use Webkul\Product\Repositories\ProductReviewRepository;
use Webkul\Shop\Http\Controllers\SitemapController;
use Webkul\Shop\Http\Requests\CartAddressRequest;

class ErosAllureServiceProvider extends ServiceProvider
{
    /** Extend Bagisto's existing services without replacing framework files. */
    public function register(): void
    {
        $this->app['config']->set('app.name', 'ErosAllure');
        $this->app['config']->set('app.default_country', 'US');

        $this->callAfterResolving('translation.loader', function ($loader) {
            $loader->addPath(resource_path('erosallure/lang'));
        });

        $this->app->scoped(ErosAllure\Catalog\CategoryChoices::class);
        $this->app->bind(DatabaseSeeder::class, ErosAllure\Catalog\InstallerSeeder::class);
        $this->app->bind(ProductRepository::class, ErosAllure\Catalog\StoreProductRepository::class);

        $this->app->bind(ProductForm::class, ErosAllure\ProductForm::class);
        $this->app->bind(ProductDataGrid::class, ErosAllure\ProductDataGrid::class);
        $this->app->bind(OrderDataGrid::class, ErosAllure\OrderDataGrid::class);
        $this->app->bind(SEO::class, ErosAllure\ProductSEO::class);
        $this->app->bind(CartAddressRequest::class, ErosAllure\CartAddressRequest::class);
        $this->app->bind(SitemapController::class, ErosAllure\SitemapController::class);
        $this->app->bind(ProductReviewRepository::class, ErosAllure\ProductReviewRepository::class);
        $this->app->bind(FullPageCacheProfile::class, ErosAllure\GoogleShopping\CacheProfile::class);
    }

    /** Attach private sourcing controls to existing Bagisto view and order events. */
    public function boot(): void
    {
        $this->app->singleton('product.search.engine.elastic', ErosAllure\Catalog\DepartmentElasticSearch::class);
        $this->app['config']->set('core', array_merge(array_values(array_filter(config('core', []), fn ($item) => $item['key'] !== 'catalog.products.erosallure_content')), [[
            'key' => 'catalog.products.erosallure_content', 'name' => 'erosallure-catalog.ai-title', 'info' => 'erosallure-catalog.ai-info', 'sort' => 90,
            'fields' => [['name' => 'credentials', 'title' => 'erosallure-catalog.ai-title', 'type' => 'blade', 'path' => 'erosallure.admin.content-settings-link']],
        ]]));
        if ($this->app->runningInConsole()) {
            $this->commands([ErosAllure\GoogleShopping\AssignUpcs::class, ErosAllureFetchCatalogImages::class, ErosAllureActivateVerifiedVariants::class, ErosAllureRepairCatalogVariants::class]);
        }
        $this->loadRoutesFrom(base_path('routes/erosallure.php'));
        $this->loadRoutesFrom(base_path('routes/erosallure-import.php'));
        $this->loadRoutesFrom(base_path('routes/erosallure-google.php'));
        $this->app['config']->set('menu.admin', array_merge(config('menu.admin', []), [[
            'key' => 'marketing.google_shopping', 'name' => 'erosallure-google.title',
            'route' => 'admin.marketing.google_shopping.index', 'sort' => 10, 'icon' => '',
        ]]));
        $this->app['config']->set('acl', array_merge(config('acl', []), require base_path('config/erosallure-google-acl.php')));
        $this->app['config']->set('menu.admin', array_merge(array_values(array_filter(config('menu.admin', []), fn ($item) => $item['key'] !== 'catalog.aliexpress')), [[
            'key' => 'catalog.aliexpress', 'name' => 'erosallure-import.title',
            'route' => 'admin.catalog.aliexpress.index', 'sort' => 5, 'icon' => '',
        ]]));
        $this->app['config']->set('acl', array_merge(array_values(array_filter(config('acl', []), fn ($item) => ! in_array($item['key'], ['catalog.aliexpress', 'catalog.aliexpress.settings'], true))), require base_path('config/erosallure-import-acl.php')));

        Event::listen('checkout.order.save.after', [ErosAllure\SupplierRepository::class, 'snapshot']);
        Event::listen('checkout.order.save.before', [ErosAllure\Delivery::class, 'validate']);
        Event::listen('catalog.product.update.after', [ErosAllure\SupplierRepository::class, 'saveVariantLinks']);
        Event::listen('catalog.product.create.after', [ErosAllure\GoogleShopping\ProductDataRepository::class, 'saved']);
        Event::listen('catalog.product.update.after', [ErosAllure\GoogleShopping\ProductDataRepository::class, 'saved']);

        Event::listen('bagisto.admin.catalog.product.edit.form.after', function ($manager) {
            $manager->addTemplate('erosallure.admin.supplier-field');
            $manager->addTemplate('erosallure.admin.google-product-fields');
        });

        Event::listen('bagisto.admin.sales.order.list.after', function ($manager) {
            $manager->addTemplate('erosallure.admin.order-sources');
        });

        Event::listen('bagisto.shop.products.view.buy_now.before', function ($manager) {
            $manager->addTemplate('erosallure.storefront.continue-checkout');
            $manager->addTemplate('erosallure.storefront.discreet-packaging');
        });
    }
}
