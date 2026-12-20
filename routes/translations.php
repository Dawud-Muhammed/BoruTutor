<?php

declare(strict_types=1);

use App\Http\Controllers\TranslationController;
use Illuminate\Support\Facades\Route;

if (! app()->environment('local', 'testing')) {
    return;
}

Route::get('translation-demo', [TranslationController::class, 'demo'])->name('translations.demo');
Route::post('translations/{source}', [TranslationController::class, 'resolve'])
    ->whereUuid('source')->middleware('throttle:90,1,translation-request:')->name('translations.request');
Route::get('translations/{source}', [TranslationController::class, 'resolve'])
    ->whereUuid('source')->middleware('throttle:360,1,translation-poll:')->name('translations.poll');
