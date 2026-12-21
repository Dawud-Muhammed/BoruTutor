<?php

declare(strict_types=1);

use App\Http\Controllers\StudyGroupController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('groups')->name('groups.')->controller(StudyGroupController::class)
    ->where(['group' => '[1-9][0-9]{0,17}', 'invitation' => '[1-9][0-9]{0,17}'])->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('{group}', 'show')->name('show');
        Route::post('/', 'store')->middleware('throttle:6,1,group-create:')->name('store');
        Route::post('{group}/invite', 'invite')->middleware('throttle:8,1,group-invite:')->name('invite');
        Route::post('invitations/{invitation}', 'decision')->middleware('throttle:20,1,group-decide:')->name('decision');
        Route::post('{group}/members', 'members')->middleware('throttle:20,1,group-change:')->name('members');
        Route::post('{group}/concerns', 'concerns')->middleware('throttle:4,1,group-concern:')->name('concerns');
    });
