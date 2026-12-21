<?php

declare(strict_types=1);

use App\Http\Controllers\FamilyController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('family')->name('family.')->controller(FamilyController::class)->group(function (): void {
    Route::get('/', 'index')->name('index');
    Route::post('requests', 'requestLink')->middleware('throttle:6,1,guardian:')->name('request');
    Route::post('links/{link}', 'change')->where('link', '[1-9][0-9]{0,17}')->middleware('throttle:30,1,guardian-link:')->name('change');
    Route::post('roster', 'save')->middleware('throttle:20,1,family:')->name('save');
});
