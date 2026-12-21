<?php

declare(strict_types=1);

use App\Http\Controllers\ContentController;
use App\Http\Controllers\DraftTranslationController;
use App\Support\Localization\Languages;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('owner/content')->controller(ContentController::class)
    ->where(['locale' => implode('|', array_keys(Languages::SUPPORTED)), 'revision' => '[1-9][0-9]{0,17}'])
    ->group(static function (): void {
        Route::get('/', 'index')->name('owner.content');
        Route::get('{revision}/preview', 'preview')->name('owner.content.preview');
        Route::post('review', 'review')->middleware('throttle:100,1,content-review:')->name('owner.content.review');
        Route::post('release', 'release')->middleware('throttle:20,1,content-release:')->name('owner.content.release');
        Route::middleware('throttle:45,1,content:')->group(static function (): void {
            Route::post('{locale}/draft', 'draft')->name('owner.content.draft');
            Route::post('{locale}/publish', 'publish')->name('owner.content.publish');
            Route::post('{locale}/restore', 'restore')->name('owner.content.restore');
        });
    });

Route::post('owner/content/translations', DraftTranslationController::class)
    ->middleware(['auth', 'throttle:20,1,content-translation:'])->name('owner.content.translations');
