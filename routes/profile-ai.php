<?php

declare(strict_types=1);

use App\Http\Controllers\ProfileWritingController;
use App\Http\Controllers\PublicTranslationController;
use Illuminate\Support\Facades\Route;

if (! app()->environment('local', 'testing')) {
    return;
}

Route::post('profile/writing', ProfileWritingController::class)
    ->middleware(['auth', 'throttle:12,1,profile-writing:'])->name('profile.writing');
Route::match(['GET', 'POST'], 'tutors/{publicId}/translation', PublicTranslationController::class)
    ->whereUuid('publicId')->middleware('throttle:90,1,tutor-translation:')->name('tutors.translation');
