<?php

use App\ErosAllure\CheckoutController;
use App\ErosAllure\SitemapController;
use Illuminate\Support\Facades\Route;
use Webkul\Core\Http\Middleware\PreventRequestsDuringMaintenance;

Route::middleware(['web', 'shop'])->group(function () {
    Route::view('guides/find-your-fit', 'shop::home.find-your-fit')
        ->middleware(PreventRequestsDuringMaintenance::class)
        ->name('shop.erosallure.find_your_fit');

    Route::get('erosallure-sitemap-pages.xml', [SitemapController::class, 'pages'])
        ->name('shop.erosallure.sitemap_pages');

    Route::get('erosallure-sitemap-products-{page}.xml', [SitemapController::class, 'products'])
        ->whereNumber('page')->name('shop.erosallure.sitemap_products');

    Route::middleware(PreventRequestsDuringMaintenance::class)
        ->prefix('api/checkout/onepage')->name('shop.erosallure.checkout.')
        ->controller(CheckoutController::class)->group(function () {
            Route::post('proceed', 'proceed')->name('proceed');
            Route::post('select-shipping', 'shipping')->name('shipping');
        });
});
