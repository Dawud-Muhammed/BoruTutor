<?php

declare(strict_types=1);

use App\Http\Controllers\ObservationController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('observation')->name('observation.')->controller(ObservationController::class)
    ->where(['revision' => '[1-9][0-9]{0,17}', 'requestId' => '[1-9][0-9]{0,17}'])->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::middleware('throttle:30,1,observation:')->group(function (): void {
            Route::post('request/{revision}', 'request')->name('request');
            Route::post('{requestId}', 'respond')->name('respond');
        });
    });
