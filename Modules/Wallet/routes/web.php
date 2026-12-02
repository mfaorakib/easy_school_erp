<?php

use Illuminate\Support\Facades\Route;
use Modules\Wallet\Http\Controllers\HistoryController;
use Modules\Wallet\Http\Controllers\TransactionController;
use Modules\Wallet\Http\Controllers\WalletController;

Route::middleware('auth')->prefix('wallet')->name('wallet.')->group(function () {
    // The trash routes (restore / force / bulk) come BEFORE the resource so "bulk" is not read as an id.
    Route::trashRoutes('wallets', WalletController::class, 'wallets');
    Route::resource('wallets', WalletController::class)->parameters(['wallets' => 'wallet']);

    Route::trashRoutes('transactions', TransactionController::class, 'transactions');
    Route::resource('transactions', TransactionController::class)->except('create')
        ->parameters(['transactions' => 'transaction']);

    Route::get('history', [HistoryController::class, 'index'])->name('history.index');
});
