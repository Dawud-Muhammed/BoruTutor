<?php

declare(strict_types=1);

use App\Http\Controllers\Settings\SupportController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function (): void {
    Route::get('settings/support', [SupportController::class, 'edit'])->name('support.edit');
    Route::patch('settings/support', [SupportController::class, 'update'])->middleware('throttle:30,1,support:')->name('support.update');
});
