<?php

declare(strict_types=1);

use App\Http\Controllers\BookingController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->controller(BookingController::class)->prefix('bookings')->name('bookings.')->group(function (): void {
    Route::get('/', 'index')->name('index');
    Route::post('read', 'listing')->middleware('throttle:90,1,booking-list:')->name('listing');
    Route::prefix('reserve/{publicId}')->whereUuid('publicId')->group(function (): void {
        Route::get('/', 'review')->name('review');
        Route::post('read', 'preview')->middleware('throttle:60,1,booking-review:')->name('preview');
        Route::post('/', 'reserve')->middleware('throttle:20,1,booking-reserve:')->name('reserve');
    });
    Route::prefix('{publicId}')->whereUuid('publicId')->group(function (): void {
        Route::get('/', 'show')->name('show');
        Route::post('read', 'read')->middleware('throttle:90,1,booking-read:')->name('read');
        Route::post('/', 'store')->middleware('throttle:30,1,booking-store:')->name('store');
    });
});
