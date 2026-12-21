<?php

declare(strict_types=1);

use App\Http\Controllers\ProfileMediaController;
use Illuminate\Support\Facades\Route;

Route::controller(ProfileMediaController::class)->group(function (): void {
    Route::get('tutors/{publicId}/portrait/{revision}', 'portrait')->whereUuid('publicId')
        ->where('revision', '[1-9][0-9]{0,17}')->name('portrait.show');

    Route::middleware('auth')->name('evidence.')->group(function (): void {
        Route::get('profile/evidence/{uuid}', 'show')->whereUuid('uuid')->name('show');
        Route::get('staff/verifications/{submission}/evidence/{uuid}', 'review')
            ->where('submission', '[1-9][0-9]{0,17}')->whereUuid('uuid')->name('review');
        Route::middleware('throttle:'.config('media.changes_per_minute').',1,evidence:')->group(function (): void {
            $path = 'profile/qualifications/{qualification}/evidence';
            Route::post($path, 'store')->where('qualification', '[1-9][0-9]{0,17}')->name('store');
            Route::delete($path, 'destroy')->where('qualification', '[1-9][0-9]{0,17}')->name('destroy');
        });
    });
});
