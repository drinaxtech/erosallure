<?php

use App\ErosAllure\SitemapController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'shop'])->group(function () {
    Route::get('erosallure-sitemap-pages.xml', [SitemapController::class, 'pages'])
        ->name('shop.erosallure.sitemap_pages');

    Route::get('erosallure-sitemap-products-{page}.xml', [SitemapController::class, 'products'])
        ->whereNumber('page')->name('shop.erosallure.sitemap_products');
});
