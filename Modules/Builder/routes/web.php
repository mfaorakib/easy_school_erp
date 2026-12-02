<?php

use Illuminate\Support\Facades\Route;
use Modules\Builder\Http\Controllers\BlockController;
use Modules\Builder\Http\Controllers\ContactController;
use Modules\Builder\Http\Controllers\MenuController;
use Modules\Builder\Http\Controllers\MessageController;
use Modules\Builder\Http\Controllers\PageController;
use Modules\Builder\Http\Controllers\PreviewController;
use Modules\Builder\Http\Controllers\PublicController;
use Modules\Builder\Http\Controllers\SettingController;
use Modules\Builder\Http\Controllers\SliderController;
use Modules\Builder\Http\Controllers\TestimonialController;
use Modules\Builder\Http\Middleware\PublicSiteHeaders;
use Modules\Builder\Http\Middleware\ThrottleSubmissions;

/*
 * Public website (no auth) — the frontend the Builder composes.
 */
Route::middleware(PublicSiteHeaders::class)->group(function () {
    Route::get('/', [PublicController::class, 'home'])->name('builder.home');
    Route::get('/p/{slug}', [PublicController::class, 'page'])->name('builder.page');
    // Spam guard on an unauthenticated form: 5 submissions per minute per IP,
    // refused with a readable page rather than a bare 429 error.
    Route::post('/contact', [ContactController::class, 'submit'])
        ->middleware(ThrottleSubmissions::class)
        ->name('builder.contact.submit');
});

/*
 * Admin builder (auth).
 */
Route::middleware('auth')->prefix('builder')->name('builder.')->group(function () {
    // Pages
    Route::trashRoutes('pages', PageController::class, 'pages');   // pages.bulk / .restore / .force
    Route::resource('pages', PageController::class)->parameters(['pages' => 'page']);
    Route::post('pages/{page}/home', [PageController::class, 'makeHome'])->name('pages.home');
    Route::get('pages/{page}/preview', [PreviewController::class, 'show'])->name('pages.preview');

    // Section editor
    Route::get('pages/{page}/blocks', [BlockController::class, 'index'])->name('blocks.index');
    Route::post('pages/{page}/blocks', [BlockController::class, 'store'])->name('blocks.store');
    Route::post('pages/{page}/blocks/reorder', [BlockController::class, 'reorder'])->name('blocks.reorder');
    Route::put('blocks/{block}', [BlockController::class, 'update'])->name('blocks.update');
    Route::post('blocks/{block}/move', [BlockController::class, 'move'])->name('blocks.move');
    Route::post('blocks/{block}/duplicate', [BlockController::class, 'duplicate'])->name('blocks.duplicate');
    Route::delete('blocks/{block}', [BlockController::class, 'destroy'])->name('blocks.destroy');

    // Menus + items. The menu items are the resource ({item}); the `menus.items.*` routes below are
    // the original per-item endpoints (add to a menu, move up/down) and stay as they were.
    Route::trashRoutes('menus', MenuController::class, 'menus');   // menus.bulk / .restore / .force
    Route::resource('menus', MenuController::class)->parameters(['menus' => 'item']);
    Route::post('menus/{menu}/items', [MenuController::class, 'addItem'])->name('menus.items.add');
    Route::put('menu-items/{item}', [MenuController::class, 'updateItem'])->name('menus.items.update');
    Route::post('menu-items/{item}/move', [MenuController::class, 'moveItem'])->name('menus.items.move');
    Route::delete('menu-items/{item}', [MenuController::class, 'removeItem'])->name('menus.items.remove');

    // Sliders + Testimonials
    Route::trashRoutes('sliders', SliderController::class, 'sliders');
    Route::resource('sliders', SliderController::class);
    Route::trashRoutes('testimonials', TestimonialController::class, 'testimonials');
    Route::resource('testimonials', TestimonialController::class);

    // Contact / newsletter inbox
    Route::trashRoutes('messages', MessageController::class, 'messages');
    Route::get('messages', [MessageController::class, 'index'])->name('messages.index');
    Route::get('messages/{message}', [MessageController::class, 'show'])->name('messages.show');
    Route::delete('messages/{message}', [MessageController::class, 'destroy'])->name('messages.destroy');

    // Site settings
    Route::get('settings', [SettingController::class, 'edit'])->name('settings.edit');
    Route::put('settings', [SettingController::class, 'update'])->name('settings.update');
});
