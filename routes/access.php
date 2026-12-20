<?php

declare(strict_types=1);

use App\Http\Controllers\Access\AdministrationController;
use App\Http\Controllers\Access\DashboardController;
use App\Http\Controllers\Access\ReviewController;
use App\Http\Controllers\Access\RoleController;
use App\Http\Controllers\Access\StaffController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function (): void {
    Route::get('dashboard', [DashboardController::class, 'show'])->name('dashboard');
    Route::get('workspace/version', [DashboardController::class, 'version'])->name('workspace.version');
    Route::post('workspace/activity', [DashboardController::class, 'activity'])->block(5, 5)->name('workspace.activity');

    Route::prefix('owner')->name('owner.')->where(['person' => '[1-9][0-9]{0,17}', 'role' => '[1-9][0-9]{0,17}', 'record' => '[1-9][0-9]{0,17}'])->group(function (): void {
        Route::controller(AdministrationController::class)->group(function (): void {
            Route::get('staff', 'staff')->name('staff');
            Route::get('staff/{person}', 'person')->name('person');
            Route::get('roles', 'roles')->name('roles');
            Route::get('roles/{role}', 'role')->name('role');
            Route::get('permissions', 'permissions')->name('permissions');
            Route::get('queues', 'queues')->name('queues');
            Route::get('audit', 'audit')->name('audit');
        });
        Route::middleware('throttle:45,1,access:')->group(function (): void {
            Route::post('staff', [StaffController::class, 'invite'])->middleware('throttle:10,1,invite:')->name('invite');
            Route::post('staff/{person}/status', [StaffController::class, 'status'])->name('status');
            Route::post('staff/{person}/assign', [StaffController::class, 'assign'])->name('assign');
            Route::post('staff/{person}/revoke', [StaffController::class, 'revoke'])->name('revoke');
            Route::post('queues/{record}/reassign', [StaffController::class, 'reassign'])->name('reassign');
            Route::post('roles', [RoleController::class, 'create'])->name('create');
            Route::post('roles/{role}', [RoleController::class, 'update'])->name('update');
            Route::post('roles/{role}/archive', [RoleController::class, 'archive'])->name('archive');
        });
    });

    Route::prefix('staff/reviews')->name('staff.')->controller(ReviewController::class)
        ->where(['record' => '[1-9][0-9]{0,17}'])->group(function (): void {
            Route::get('/', 'index')->name('reviews');
            Route::get('{record}', 'show')->name('record');
            Route::post('{record}/check', 'check')->middleware('throttle:12,1,check:')->name('check');
        });
});
