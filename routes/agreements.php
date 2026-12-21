<?php

declare(strict_types=1);

use App\Http\Controllers\AgreementController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->controller(AgreementController::class)->prefix('agreements')->name('agreements.')->group(function (): void {
    Route::get('/', 'index')->name('index');
    Route::post('read', 'listing')->middleware('throttle:90,1,agreements-list:')->name('listing');
    Route::prefix('{publicId}')->whereUuid('publicId')->group(function (): void {
        Route::get('/', 'show')->name('show');
        Route::get('review', 'show')->middleware('password.confirm')->name('review');
        Route::post('read', 'read')->middleware('throttle:90,1,agreements-read:')->name('read');
        Route::post('preview', 'preview')->middleware('throttle:90,1,agreements-preview:')->name('preview');
        Route::post('/', 'store')->middleware('throttle:40,1,agreements-store:')->name('store');
        Route::post('accept', 'accept')->middleware(['password.confirm', 'throttle:20,1,agreements-accept:'])->name('accept');
    });
});
