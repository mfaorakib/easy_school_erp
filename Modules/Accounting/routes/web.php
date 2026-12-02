<?php

use Illuminate\Support\Facades\Route;
use Modules\Accounting\Http\Controllers\AccountHeadController;
use Modules\Accounting\Http\Controllers\BankAccountController;
use Modules\Accounting\Http\Controllers\ReportController;
use Modules\Accounting\Http\Controllers\TransactionController;
use Modules\Accounting\Http\Controllers\TransferController;

Route::middleware('auth')->prefix('accounting')->name('accounting.')->group(function () {
    // Heads + bank accounts. The trash routes (restore / force / bulk) come BEFORE the
    // resource so "bulk" is not read as an id.
    Route::trashRoutes('heads', AccountHeadController::class, 'heads');
    Route::resource('heads', AccountHeadController::class)->parameters(['heads' => 'head']);

    Route::trashRoutes('bank-accounts', BankAccountController::class, 'banks');
    Route::resource('bank-accounts', BankAccountController::class)
        ->parameters(['bank-accounts' => 'bankAccount'])->names('banks');

    // Income + expense transactions — the `type` query selects income/expense
    Route::trashRoutes('transactions', TransactionController::class, 'transactions');
    Route::get('transactions/{transaction}/attachment', [TransactionController::class, 'attachment'])->withTrashed()->name('transactions.attachment');
    Route::resource('transactions', TransactionController::class)
        ->parameters(['transactions' => 'transaction']);

    // Transfers between bank accounts + the summary report
    Route::trashRoutes('transfers', TransferController::class, 'transfers');
    Route::resource('transfers', TransferController::class)
        ->parameters(['transfers' => 'transfer']);
    Route::get('summary', [ReportController::class, 'summary'])->name('summary');
});
