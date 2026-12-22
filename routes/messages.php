<?php

declare(strict_types=1);

use App\Http\Controllers\ChannelController;
use App\Http\Controllers\MessageController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->controller(MessageController::class)->prefix('messages')->name('messages.')->group(function (): void {
    Route::get('/', 'index')->name('index');
    Route::post('listing', 'listing')->middleware('throttle:120,1,threads:')->name('listing');
    Route::post('contexts', 'contexts')->middleware('throttle:90,1,contexts:')->name('contexts');
    Route::post('open', 'open')->middleware('throttle:30,1,open:')->name('open');
    Route::prefix('{publicId}')->whereUuid('publicId')->group(function (): void {
        Route::get('/', 'index')->name('show');
        Route::post('history', 'history')->middleware('throttle:150,1,history:')->name('history');
        Route::post('send', 'send')->middleware('throttle:40,1,send:')->name('send');
        Route::post('read', 'read')->middleware('throttle:90,1,seen:')->name('read');
        Route::post('upload', 'upload')->middleware('throttle:12,1,upload:')->name('upload');
        Route::get('attachments/{attachment}', 'download')->whereUuid('attachment')->middleware('throttle:40,1,attachment:')->name('download');
    });
});

Route::post('broadcasting/auth', ChannelController::class)
    ->middleware(['auth', 'throttle:90,1,channels:'])->name('broadcasting.auth');
