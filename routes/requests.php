<?php

declare(strict_types=1);

use App\Http\Controllers\TutoringRequestController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'throttle:60,1,tutoring-request:'])->prefix('requests')->name('requests.')->controller(TutoringRequestController::class)->group(function (): void {
    Route::get('/', 'index')->name('index');
    Route::get('create', 'create')->name('create');
    Route::post('/', 'store')->name('store');
    Route::get('{publicId}', 'show')->whereUuid('publicId')->name('show');
    Route::put('{publicId}', 'update')->whereUuid('publicId')->name('update');
    Route::post('{publicId}/transition', 'transition')->whereUuid('publicId')->name('transition');
});
