<?php

declare(strict_types=1);

use App\Http\Controllers\NotificationController;
use Illuminate\Support\Facades\Route;

Route::prefix('notifications')->name('notifications.')->middleware(['auth', 'throttle:90,1,inbox:'])
    ->controller(NotificationController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('history', 'history')->name('history');
        Route::get('status', 'status')->name('status');
        Route::patch('preferences', 'preferences')->middleware('throttle:20,1,preferences:')->name('preferences');
        Route::get('preview', 'preview')->name('preview');
        Route::patch('read', 'read')->name('all');
        Route::patch('{notification}/read', 'read')->whereUuid('notification')->name('read');
    });
