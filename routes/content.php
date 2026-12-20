<?php

declare(strict_types=1);

use App\Http\Controllers\ContentController;
use App\Support\Localization\Languages;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('owner/content')->controller(ContentController::class)
    ->where(['locale' => implode('|', array_keys(Languages::SUPPORTED)), 'revision' => '[1-9][0-9]{0,17}'])
    ->group(static function (): void {
        Route::get('/', 'index')->name('owner.content');
        Route::get('{revision}/preview', 'preview')->name('owner.content.preview');
        Route::middleware('throttle:45,1,content:')->group(static function (): void {
            Route::post('{locale}/draft', 'draft')->name('owner.content.draft');
            Route::post('{locale}/publish', 'publish')->name('owner.content.publish');
            Route::post('{locale}/restore', 'restore')->name('owner.content.restore');
        });
    });
