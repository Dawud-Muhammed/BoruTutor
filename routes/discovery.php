<?php

declare(strict_types=1);

use App\Http\Controllers\BookmarkController;
use App\Http\Controllers\DiscoveryController;
use App\Http\Controllers\ServiceAreaController;
use Illuminate\Support\Facades\Route;

Route::prefix('tutors')->name('discovery.')->controller(DiscoveryController::class)->group(function (): void {
    Route::get('/', 'index')->middleware('throttle:120,1,discovery:')->name('index');
    Route::post('search', 'search')->middleware('throttle:45,1,discovery-search:')->name('search');
    Route::post('compare', 'compare')->middleware('throttle:30,1,discovery-compare:')->name('compare');
    Route::get('{publicId}/sign-in', 'signIn')->whereUuid('publicId')->middleware('throttle:15,1,save-intent:')->name('signIn');
});
Route::middleware('auth')->group(function (): void {
    Route::post('profile/service-area', ServiceAreaController::class)->middleware('throttle:12,1,coverage:')->name('profile.coverage');
    Route::prefix('saved-tutors')->name('bookmarks.')->controller(BookmarkController::class)
        ->middleware('throttle:60,1,bookmarks:')->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::put('{publicId}', 'store')->whereUuid('publicId')->name('store');
            Route::delete('{publicId}', 'destroy')->whereUuid('publicId')->name('destroy');
        });
});
