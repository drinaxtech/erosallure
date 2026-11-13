<?php

use App\ErosAllure\Import\ImportController;
use Illuminate\Support\Facades\Route;
use Webkul\Core\Http\Middleware\NoCacheMiddleware;
use Webkul\Core\Http\Middleware\PreventRequestsDuringMaintenance;

Route::middleware(['web', 'admin', NoCacheMiddleware::class, PreventRequestsDuringMaintenance::class])
    ->prefix(config('app.admin_url').'/catalog/aliexpress')->name('admin.catalog.aliexpress.')
    ->controller(ImportController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/drafts', 'listing')->name('listing');
        Route::get('/sample', 'sample')->name('sample');
        Route::get('/extension', 'extension')->name('extension');
        Route::post('/upload', 'upload')->middleware('throttle:20,1')->name('upload');
        Route::post('/prices', 'prices')->name('prices');
        Route::post('/rewrite', 'rewrite')->middleware('throttle:6,1')->name('rewrite');
        Route::put('/settings', 'settings')->name('settings');
        Route::get('/drafts/{id}', 'show')->whereNumber('id')->name('show');
        Route::put('/drafts/{id}', 'save')->whereNumber('id')->name('save');
        Route::post('/drafts/{id}/step', 'step')->whereNumber('id')->name('step');
        Route::delete('/drafts/{id}', 'discard')->whereNumber('id')->name('discard');
    });
