<?php

declare(strict_types=1);

use App\Http\Controllers\Auth\StaffInvitationController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function (): void {
    Route::get('staff-invitation', [StaffInvitationController::class, 'show'])->name('invitation.show');
    Route::post('staff-invitation', [StaffInvitationController::class, 'accept'])
        ->middleware(['throttle:mobile', 'throttle:verification'])->block(5, 5)->name('invitation.accept');
});
