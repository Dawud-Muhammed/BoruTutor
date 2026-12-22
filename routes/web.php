<?php

declare(strict_types=1);

use App\Http\Controllers\AiConsentController;
use App\Http\Controllers\Auth\EnrollmentController;
use App\Http\Controllers\Auth\GoogleController;
use App\Http\Controllers\Auth\RecoveryController;
use App\Http\Controllers\Auth\VerificationController;
use App\Http\Controllers\DisplayPreferenceController;
use App\Http\Controllers\LanguageController;
use App\Http\Controllers\PublicSiteController;
use Illuminate\Support\Facades\Route;

Route::post('local-ai', AiConsentController::class)->middleware('throttle:12,1,local-ai:')->block(5, 5)->name('ai.consent');
Route::post('language', LanguageController::class)->block(5, 5)->name('language.update');
Route::patch('preferences', DisplayPreferenceController::class)->middleware('throttle:120,1,preferences:')->block(5, 5)->name('preferences.update');
foreach (PublicSiteController::PAGES as $path => $name) {
    if ($path === 'find-work') {
        continue;
    }
    Route::get($path === 'home' ? '/' : $path, [PublicSiteController::class, 'show'])->name($name);
}
require __DIR__.'/commission.php';
require __DIR__.'/commercial.php';
require __DIR__.'/agreements.php';
require __DIR__.'/bookings.php';
require __DIR__.'/content.php';
require __DIR__.'/branding.php';
require __DIR__.'/identity.php';
require __DIR__.'/access.php';

Route::get('auth/google/callback', [GoogleController::class, 'callback'])->middleware('throttle:20,1')->block(20, 10)->name('google.callback');

Route::middleware('guest')->group(function (): void {
    Route::post('auth/google', [GoogleController::class, 'start'])->middleware('throttle:10,1')->name('google.start');
    Route::post('auth/google/cancel', [GoogleController::class, 'cancel'])->name('google.cancel');

    Route::get('register', [EnrollmentController::class, 'create'])->name('register');
    Route::post('register', [EnrollmentController::class, 'store'])->middleware('throttle:mobile')->name('register.store');
    Route::inertia('enrol-mobile', 'auth/legacy')->name('legacy.create');
    Route::post('enrol-mobile', [EnrollmentController::class, 'legacy'])->middleware(['throttle:legacy', 'throttle:mobile'])->name('legacy.store');

    Route::inertia('forgot-password', 'auth/forgot-password')->name('password.request');
    Route::post('forgot-password', [RecoveryController::class, 'store'])->middleware('throttle:mobile')->name('password.recover');
    Route::get('reset-password', [RecoveryController::class, 'edit'])->name('password.reset');
    Route::post('reset-password', [RecoveryController::class, 'update'])->middleware('throttle:6,1')->name('password.update');
});

Route::get('verify-mobile', [VerificationController::class, 'show'])->name('verification.notice');
Route::post('verify-mobile', [VerificationController::class, 'verify'])->middleware('throttle:verification')->name('verification.verify');
Route::post('verify-mobile/resend', [VerificationController::class, 'resend'])->middleware('throttle:verification')->name('verification.send');
Route::post('cancel-verification', [VerificationController::class, 'cancel'])->name('flow.cancel');

require __DIR__.'/settings.php';
require __DIR__.'/photo.php';
require __DIR__.'/notifications.php';
require __DIR__.'/messages.php';
require __DIR__.'/support.php';
require __DIR__.'/profile-ai.php';
require __DIR__.'/profile-media.php';
require __DIR__.'/discovery.php';
require __DIR__.'/offers.php';
require __DIR__.'/work.php';
require __DIR__.'/profiles.php';
require __DIR__.'/family.php';
require __DIR__.'/requests.php';
require __DIR__.'/groups.php';
require __DIR__.'/observation.php';
require __DIR__.'/assistant.php';
require __DIR__.'/translations.php';

Route::any('{missing}', static fn () => abort(404))->where('missing', '.*')->fallback();
