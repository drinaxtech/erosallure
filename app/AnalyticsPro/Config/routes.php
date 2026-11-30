<?php
use App\AnalyticsPro\Http\AdminController;
use App\AnalyticsPro\Http\ShopController;
use Illuminate\Support\Facades\Route;
use Webkul\Core\Http\Middleware\NoCacheMiddleware;
use Webkul\Core\Http\Middleware\PreventRequestsDuringMaintenance;

Route::middleware(['web','admin',NoCacheMiddleware::class,PreventRequestsDuringMaintenance::class])
    ->prefix(config('app.admin_url').'/marketing/analytics-pro')->name('admin.marketing.analytics_pro.')->group(function () {
        Route::get('/',[AdminController::class,'index'])->name('index');
        Route::post('/google-report',[\App\AnalyticsPro\Http\GoogleReportController::class,'report'])
            ->middleware('throttle:6,1')->name('google_report');
        Route::post('/credentials',[AdminController::class,'credential'])->middleware('throttle:15,1')->name('credentials');
    });
Route::middleware(['web','shop',NoCacheMiddleware::class,\App\AnalyticsPro\Http\PreserveCheckoutFlash::class,PreventRequestsDuringMaintenance::class,'throttle:120,1'])
    ->prefix('analytics-pro')->name('shop.analytics_pro.')->group(function () {
        Route::get('/google-tag/state',[\App\AnalyticsPro\Http\GoogleTagController::class,'state'])->name('google_tag.state');
        Route::post('/google-tag/consent',[\App\AnalyticsPro\Http\GoogleTagController::class,'consent'])->middleware('throttle:12,1')->name('google_tag.consent');
        Route::post('/google-tag/purchase',[\App\AnalyticsPro\Http\GoogleTagController::class,'purchase'])->name('google_tag.purchase');
        Route::post('/google-tag/journey',[\App\AnalyticsPro\Http\GoogleTagController::class,'journey'])->name('google_tag.journey');
        Route::get('/state',[ShopController::class,'state'])->name('state');
        Route::post('/consent',[ShopController::class,'consent'])->middleware('throttle:12,1')->name('consent');
        Route::post('/events',[ShopController::class,'collect'])->name('events');
    });
