<?php

use Illuminate\Support\Facades\Route;
use Modules\Inventory\Http\Controllers\IssueController;
use Modules\Inventory\Http\Controllers\ItemCategoryController;
use Modules\Inventory\Http\Controllers\ItemController;
use Modules\Inventory\Http\Controllers\ItemStoreController;
use Modules\Inventory\Http\Controllers\ReceiveController;
use Modules\Inventory\Http\Controllers\SellController;
use Modules\Inventory\Http\Controllers\SupplierController;

Route::middleware('auth')->prefix('inventory')->name('inventory.')->group(function () {
    // Master data: trash routes first so `bulk` is not read as an id.
    Route::trashRoutes('categories', ItemCategoryController::class, 'categories');
    Route::resource('categories', ItemCategoryController::class)->parameters(['categories' => 'category']);
    Route::trashRoutes('suppliers', SupplierController::class, 'suppliers');
    Route::resource('suppliers', SupplierController::class)->parameters(['suppliers' => 'supplier']);
    Route::trashRoutes('stores', ItemStoreController::class, 'stores');
    Route::resource('stores', ItemStoreController::class)->parameters(['stores' => 'store']);
    Route::trashRoutes('items', ItemController::class, 'items');
    Route::resource('items', ItemController::class)->parameters(['items' => 'item']);

    // Stock movements are ledger-like: no bulk delete, only per-row void (trash) / restore / delete forever.
    Route::post('receive/{id}/restore', [ReceiveController::class, 'restore'])->name('receive.restore');
    Route::delete('receive/{id}/force', [ReceiveController::class, 'forceDestroy'])->name('receive.force');
    Route::get('receive/{receive}/voucher', [ReceiveController::class, 'voucher'])->name('receive.voucher');
    Route::post('receive/{receive}/adjust', [ReceiveController::class, 'adjust'])->name('receive.adjust');
    Route::resource('receive', ReceiveController::class)->parameters(['receive' => 'receive']);

    Route::post('issue/{id}/restore', [IssueController::class, 'restore'])->name('issue.restore');
    Route::delete('issue/{id}/force', [IssueController::class, 'forceDestroy'])->name('issue.force');
    Route::post('issue/{issue}/return', [IssueController::class, 'returnItem'])->name('issue.return');
    Route::resource('issue', IssueController::class)->parameters(['issue' => 'issue']);

    Route::post('sell/{id}/restore', [SellController::class, 'restore'])->name('sell.restore');
    Route::delete('sell/{id}/force', [SellController::class, 'forceDestroy'])->name('sell.force');
    Route::get('sell/{sell}/voucher', [SellController::class, 'voucher'])->name('sell.voucher');
    Route::post('sell/{sell}/adjust', [SellController::class, 'adjust'])->name('sell.adjust');
    Route::resource('sell', SellController::class)->parameters(['sell' => 'sell']);
});
