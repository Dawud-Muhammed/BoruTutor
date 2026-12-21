<?php

declare(strict_types=1);

use App\Http\Controllers\OfferController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->controller(OfferController::class)->prefix('requests/{publicId}')->name('offers.')
    ->whereUuid('publicId')->group(function (): void {
        Route::get('proposals', 'index')->name('index');
        Route::get('invite/{publicIdTutor}', 'index')->whereUuid('publicIdTutor')->name('invite');
        Route::post('offers/read', 'read')->middleware('throttle:90,1,offers-read:')->name('read');
        Route::post('offers/preview', 'preview')->middleware('throttle:40,1,offers-preview:')->name('preview');
        Route::post('offers', 'store')->middleware('throttle:40,1,offers-store:')->name('store');
    });
