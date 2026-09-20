<?php

use App\Http\Controllers\LocaleController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PickerSearchController;
use App\Http\Controllers\PushSubscriptionController;
use Illuminate\Support\Facades\Route;

// The site root ('/') is the public website, served by the Builder module
// (Modules\Builder\routes\web.php → PublicController@home).

/*
 * PWA entry point — the manifest's start_url.
 *
 * It cannot be '/dashboard': a guardian who installs the app and launches it
 * from their home screen would land on the staff dashboard, and it cannot be
 * '/' either, because that is the public website. This one route sends each
 * visitor where they actually belong — their portal, the staff dashboard, or
 * the login page — so one installed app serves every role.
 */
Route::get('app', function () {
    if (! auth()->check()) {
        return redirect()->route('login');
    }

    return redirect()->to(
        auth()->user()->hasAnyRole([
            \Modules\Access\Enums\Role::Parents->value,
            \Modules\Access\Enums\Role::Student->value,
        ]) ? '/portal' : '/dashboard'
    );
})->name('app.home');

// Language switcher (available to everyone).
Route::get('locale/{locale}', [LocaleController::class, 'switch'])->name('locale.switch');

// Shared type-ahead picker search (student/staff), used by the picker-select.js
// component across modules. Read-only; any authenticated user may search.
Route::middleware('auth')->prefix('picker')->name('picker.')->group(function () {
    Route::get('students', [PickerSearchController::class, 'students'])->name('students');
    Route::get('staff', [PickerSearchController::class, 'staff'])->name('staff');
});

// Header notification bell (polled dropdown).
Route::middleware('auth')->prefix('notifications')->name('notifications.')->group(function () {
    Route::get('/', [NotificationController::class, 'index'])->name('index');
    Route::post('read-all', [NotificationController::class, 'markAllRead'])->name('readAll');
    Route::get('{id}/open', [NotificationController::class, 'open'])->name('open');
});

// Browser push-notification opt-in/out (one subscription per device).
Route::middleware('auth')->prefix('push-subscriptions')->name('pushSubscriptions.')->group(function () {
    Route::post('/', [PushSubscriptionController::class, 'store'])->name('store');
    Route::delete('/', [PushSubscriptionController::class, 'destroy'])->name('destroy');
});

// /dashboard is served by the Dashboard module (Modules\Dashboard\routes\web.php).
