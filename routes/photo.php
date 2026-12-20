<?php

declare(strict_types=1);

use App\Http\Controllers\Settings\ProfilePhotoController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('settings/profile/photo')->name('photo.')->controller(ProfilePhotoController::class)->group(function (): void {
    Route::get('{uuid}', 'show')->whereUuid('uuid')->name('show');
    Route::middleware('throttle:'.config('media.changes_per_minute').',1,photo:')->group(function (): void {
        Route::post('/', 'store')->name('store');
        Route::delete('/', 'destroy')->name('destroy');
    });
});
