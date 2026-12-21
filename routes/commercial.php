<?php

declare(strict_types=1);

use App\Http\Controllers\CommercialSettingsController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->controller(CommercialSettingsController::class)->group(function (): void {
    Route::get('owner/conditions', 'conditions')->name('owner.conditions');
    Route::post('owner/conditions', 'publish')->middleware('throttle:15,1,conditions:')->name('owner.conditions.store');
    Route::get('tutor/payout', 'payout')->name('tutor.payout');
    Route::post('tutor/payout', 'register')->middleware('throttle:5,1,payout:')->name('tutor.payout.store');
});
