<?php

declare(strict_types=1);

use App\Http\Controllers\MemberProfileController;
use App\Http\Controllers\VerificationController;
use Illuminate\Support\Facades\Route;

Route::get('tutors/{publicId}', [MemberProfileController::class, 'show'])->whereUuid('publicId')->name('tutors.show');

Route::middleware('auth')->prefix('profile')->name('profile.')->controller(MemberProfileController::class)->group(function (): void {
    Route::get('/', 'editor')->name('basic');
    Route::get('tutor', 'editor')->name('tutor');
    Route::get('preview', 'preview')->name('preview');
    Route::middleware('throttle:30,1,profile:')->group(function (): void {
        Route::post('/', 'save')->name('save');
        Route::post('tutor', 'details')->name('details');
        Route::post('portrait', 'portrait')->name('portrait');
        Route::post('publication', 'publication')->name('publish');
        Route::post('{kind}/submit', 'submit')->whereIn('kind', ['basic', 'tutor'])->middleware('throttle:10,1,submit:')->name('submit');
    });
});

Route::middleware('auth')->prefix('staff/verifications')->name('verifications.')->controller(VerificationController::class)
    ->where(['submission' => '[1-9][0-9]{0,17}'])->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('{submission}', 'show')->name('show');
        Route::post('{submission}', 'decide')->middleware('throttle:30,1,verdict:')->name('decide');
    });
