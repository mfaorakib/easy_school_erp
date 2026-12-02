<?php

use App\Http\Controllers\GlobalSearchController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\MenuPinController;
use App\Http\Controllers\MoreController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PickerSearchController;
use App\Http\Controllers\PushSubscriptionController;
use Illuminate\Support\Facades\Route;
use Modules\Access\Enums\Role;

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
            Role::Parents->value,
            Role::Student->value,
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

// Top-bar search: students / staff by name, number or phone. The menu half of the
// box is matched in the browser; this answers the people half and is permission gated.
Route::middleware(['auth', 'throttle:120,1'])->group(function () {
    Route::get('search', GlobalSearchController::class)->name('search');
    Route::get('search/pages', [GlobalSearchController::class, 'pages'])->name('search.pages');
});

// Pinned menu pages (favourites): list + pin/unpin, per user.
Route::middleware(['auth', 'throttle:120,1'])->prefix('pins')->name('pins.')->group(function () {
    Route::get('/', [MenuPinController::class, 'index'])->name('index');
    Route::post('toggle', [MenuPinController::class, 'toggle'])->name('toggle');
});

// Phone "More" page: the full menu as tappable cards (the phone has a bottom tab bar, not a drawer).
Route::middleware('auth')->prefix('more')->name('more.')->group(function () {
    Route::get('/', [MoreController::class, 'index'])->name('index');
    Route::get('{section}', [MoreController::class, 'section'])->where('section', '[a-z0-9_\-]+')->name('section');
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
