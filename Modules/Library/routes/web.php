<?php

use Illuminate\Support\Facades\Route;
use Modules\Library\Http\Controllers\BookCategoryController;
use Modules\Library\Http\Controllers\BookController;
use Modules\Library\Http\Controllers\IssueController;
use Modules\Library\Http\Controllers\LibraryMemberController;

Route::middleware('auth')->prefix('library')->name('library.')->group(function () {
    Route::trashRoutes('categories', BookCategoryController::class, 'categories');
    Route::resource('categories', BookCategoryController::class)->parameters(['categories' => 'category']);

    // Registered BEFORE the resource below: a literal segment sharing a
    // prefix with a resource's {book} route (e.g. books/{book}/edit) must
    // come first, or the wildcard could greedily match "export" as the id.
    Route::get('books/export/{format}', [BookController::class, 'export'])->name('books.export');
    Route::trashRoutes('books', BookController::class, 'books');
    Route::resource('books', BookController::class)->parameters(['books' => 'book']);

    Route::trashRoutes('members', LibraryMemberController::class, 'members');
    Route::resource('members', LibraryMemberController::class)->parameters(['members' => 'member']);

    // Circulation is ledger-like: no bulk delete, only per-row void (trash) / restore / delete forever.
    // Literal `history` first so it is not read as an {issue} id.
    Route::get('issue/history', [IssueController::class, 'history'])->name('issue.history');
    Route::get('issue', [IssueController::class, 'index'])->name('issue.index');
    Route::post('issue', [IssueController::class, 'store'])->name('issue.store');
    Route::post('issue/{id}/restore', [IssueController::class, 'restore'])->name('issue.restore')->whereNumber('id');
    Route::delete('issue/{id}/force', [IssueController::class, 'forceDestroy'])->name('issue.force')->whereNumber('id');
    Route::post('issue/{issue}/return', [IssueController::class, 'returnBook'])->name('issue.return');
    Route::post('issue/{issue}/collect-fine', [IssueController::class, 'collectFine'])->name('issue.collect-fine');
    Route::get('issue/{issue}/fine-receipt', [IssueController::class, 'fineReceipt'])->name('issue.fine-receipt');
    Route::get('issue/{issue}', [IssueController::class, 'show'])->name('issue.show');
    Route::get('issue/{issue}/edit', [IssueController::class, 'edit'])->name('issue.edit');
    Route::put('issue/{issue}', [IssueController::class, 'update'])->name('issue.update');
    Route::delete('issue/{issue}', [IssueController::class, 'destroy'])->name('issue.destroy');
});
