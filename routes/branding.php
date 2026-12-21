<?php

declare(strict_types=1);

use App\Http\Controllers\BrandingController;
use App\Support\Content\BrandAssets;
use Illuminate\Support\Facades\Route;

Route::controller(BrandingController::class)
    ->where(['version' => '[1-9][0-9]{0,9}', 'asset' => implode('|', array_keys(BrandAssets::OUTPUTS))])
    ->group(static function (): void {
        Route::get('brand/{version}/{asset}', 'published')->name('brand.show');
        Route::prefix('owner/branding')->middleware('auth')->group(static function (): void {
            Route::get('{version}/{asset}', 'preview')->name('owner.branding.preview');
            Route::middleware('throttle:30,1,branding:')->group(static function (): void {
                Route::post('draft', 'draft')->name('owner.branding.draft')->middleware('throttle:8,1,brand-upload:');
                Route::post('publish', 'publish')->name('owner.branding.publish');
                Route::post('restore', 'restore')->name('owner.branding.restore');
                Route::post('discard', 'discard')->name('owner.branding.discard');
            });
        });
    });
