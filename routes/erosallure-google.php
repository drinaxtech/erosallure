<?php

use App\ErosAllure\GoogleShopping\Controller;
use Illuminate\Support\Facades\Route;
use Webkul\Core\Http\Middleware\NoCacheMiddleware;
use Webkul\Core\Http\Middleware\PreventRequestsDuringMaintenance;

Route::middleware(['web', 'admin', NoCacheMiddleware::class, PreventRequestsDuringMaintenance::class])
    ->prefix(config('app.admin_url').'/marketing/google-shopping')->name('admin.marketing.google_shopping.')
    ->controller(Controller::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::put('/', 'save')->name('save');
        Route::post('/validate', 'validateFeed')->middleware('throttle:10,1')->name('validate');
        Route::get('/download', 'download')->middleware('throttle:10,1')->name('download');
    });

Route::get('/feeds/google-shopping/{token}.xml', [Controller::class, 'fetch'])
    ->where('token', '[A-Za-z0-9]{64}')
    ->middleware([NoCacheMiddleware::class, 'throttle:30,1'])
    ->name('erosallure.google.feed');
