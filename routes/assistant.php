<?php

declare(strict_types=1);

use App\Http\Controllers\AssistantController;
use Illuminate\Support\Facades\Route;

Route::prefix('assistant')->name('assistant.')->middleware('throttle:90,1,assistant:')->controller(AssistantController::class)->group(function (): void {
    Route::get('/', 'index')->name('index');
    Route::get('{conversation}', 'show')->whereUuid('conversation')->name('show');
    Route::post('messages', 'message')->middleware('throttle:20,1,assistant-messages:')->name('message');
    Route::post('confirm/{proposal}', 'confirm')->whereUuid('proposal')->middleware('auth')->name('confirm');
    Route::delete('confirm/{proposal}', 'dismiss')->whereUuid('proposal')->middleware('auth')->name('dismiss');
    Route::delete('{conversation}', 'destroy')->whereUuid('conversation')->name('destroy');
    Route::delete('/', 'clear')->name('clear');
});
