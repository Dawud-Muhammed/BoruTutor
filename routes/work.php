<?php

declare(strict_types=1);

use App\Http\Controllers\PublicTranslationController;
use App\Http\Controllers\WorkBookmarkController;
use App\Http\Controllers\WorkController;
use Illuminate\Support\Facades\Route;

Route::prefix('find-work')->controller(WorkController::class)->group(function (): void {
    Route::get('/', 'index')->middleware('throttle:120,1,work:')->name('site.work');
    Route::get('{publicId}', 'show')->whereUuid('publicId')->middleware('throttle:90,1,work-detail:')->name('work.show');
    Route::get('{publicId}/sign-in', 'signIn')->whereUuid('publicId')->middleware('throttle:15,1,work-intent:')->name('work.signIn');
});

Route::prefix('saved-work')->controller(WorkBookmarkController::class)->name('work.')
    ->middleware(['auth', 'throttle:60,1,work-bookmarks:'])->group(function (): void {
        Route::get('/', 'index')->name('saved');
        Route::put('{publicId}', 'store')->whereUuid('publicId')->name('store');
        Route::delete('{publicId}', 'destroy')->whereUuid('publicId')->name('destroy');
    });

if (app()->environment('local', 'testing')) {
    Route::match(['GET', 'POST'], 'find-work/{publicId}/translation', PublicTranslationController::class)
        ->whereUuid('publicId')->middleware('throttle:90,1,work-translation:')->name('work.translation');
}
