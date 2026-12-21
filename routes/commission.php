<?php

declare(strict_types=1);

use App\Http\Controllers\CommissionController;
use Illuminate\Support\Facades\Route;

Route::prefix('owner/commission')->name('owner.')->middleware(['auth', 'throttle:45,1,commission:'])
    ->controller(CommissionController::class)->group(function (): void {
        Route::get('/', 'show')->name('commission');
        Route::post('preview', 'preview')->name('commission.preview');
        Route::post('publish', 'publish')->name('commission.publish');
    });
