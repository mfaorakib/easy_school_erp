<?php

use Illuminate\Support\Facades\Route;
use Modules\Access\Http\Controllers\ActivityLogController;
use Modules\Access\Http\Controllers\Auth\LoginController;
use Modules\Access\Http\Controllers\Auth\PasswordResetController;
use Modules\Access\Http\Controllers\ProfileController;
use Modules\Access\Http\Controllers\RoleController;
use Modules\Access\Http\Controllers\RolePermissionController;
use Modules\Access\Http\Controllers\UserController;

// Guest
Route::middleware('guest')->group(function () {
    Route::get('login', [LoginController::class, 'show'])->name('login');
    // Credential-guessing guard: without a throttle an attacker could try
    // passwords indefinitely. 5 attempts per minute per IP is generous for a
    // human typo and useless for a brute-force script.
    Route::post('login', [LoginController::class, 'store'])->middleware('throttle:5,1');

    Route::get('forgot-password', [PasswordResetController::class, 'showLinkRequestForm'])->name('password.request');
    Route::post('forgot-password', [PasswordResetController::class, 'sendResetLinkEmail'])->middleware('throttle:5,1')->name('password.email');
    Route::get('reset-password/{token}', [PasswordResetController::class, 'showResetForm'])->name('password.reset');
    Route::post('reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:5,1')->name('password.update');
});

// Authenticated
Route::middleware('auth')->group(function () {
    Route::post('logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');
});

// Role & permission management, user accounts, audit log
Route::middleware('auth')->prefix('access')->name('access.')->group(function () {
    // Roles: no trash (Spatie roles have no deleted_at — see RoleController). The permission
    // matrix (edit/update) lives in RolePermissionController.
    Route::resource('roles', RoleController::class)->except(['edit', 'update']);
    Route::get('roles/{role}/edit', [RolePermissionController::class, 'edit'])->name('roles.edit');
    Route::put('roles/{role}', [RolePermissionController::class, 'update'])->name('roles.update');

    // User accounts. The trash routes come BEFORE the resource so `bulk` is not read as a user id.
    Route::trashRoutes('users', UserController::class, 'users');
    Route::post('users/{user}/status', [UserController::class, 'toggleStatus'])->name('users.status');
    Route::put('users/{user}/roles', [UserController::class, 'updateRoles'])->name('users.roles');
    Route::put('users/{user}/password', [UserController::class, 'resetPassword'])->name('users.password');
    Route::resource('users', UserController::class);

    Route::get('activity-logs', [ActivityLogController::class, 'index'])->name('activity-logs.index');
    Route::get('activity-logs/{activityLog}', [ActivityLogController::class, 'show'])->name('activity-logs.show');
});
