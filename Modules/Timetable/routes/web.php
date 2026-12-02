<?php

use Illuminate\Support\Facades\Route;
use Modules\Timetable\Http\Controllers\ClassroomController;
use Modules\Timetable\Http\Controllers\PeriodController;
use Modules\Timetable\Http\Controllers\ProxyBoardController;
use Modules\Timetable\Http\Controllers\ProxyClassController;
use Modules\Timetable\Http\Controllers\ProxyReportController;
use Modules\Timetable\Http\Controllers\RoutineController;
use Modules\Timetable\Http\Controllers\TimetableBuilderController;

Route::middleware('auth')->prefix('timetable')->name('timetable.')->group(function () {
    // Periods + rooms (Agent A) — trash routes first so `bulk` is never read as a record id.
    Route::trashRoutes('periods', PeriodController::class, 'periods');
    Route::resource('periods', PeriodController::class)->parameters(['periods' => 'period']);
    Route::trashRoutes('classrooms', ClassroomController::class, 'classrooms');
    Route::resource('classrooms', ClassroomController::class)->parameters(['classrooms' => 'classroom']);

    // Grid builder (Agent B)
    Route::get('builder', [TimetableBuilderController::class, 'edit'])->name('builder');
    Route::put('builder', [TimetableBuilderController::class, 'update'])->name('builder.update');

    // Read views (Agent C)
    Route::get('routine', [RoutineController::class, 'classRoutine'])->name('routine');
    Route::get('teacher', [RoutineController::class, 'teacherRoutine'])->name('teacher');

    // Proxy (substitute) classes. The fixed paths (board, report, export, bulk) come before `{proxy}`.
    Route::prefix('proxy')->name('proxy.')->group(function () {
        Route::get('board', [ProxyBoardController::class, 'board'])->name('board');
        Route::post('board', [ProxyBoardController::class, 'save'])->name('board.save');

        Route::get('report', [ProxyReportController::class, 'index'])->name('report');
        Route::get('report/print', [ProxyReportController::class, 'print'])->name('report.print');
        Route::get('report/export/{format}', [ProxyReportController::class, 'export'])->name('report.export');

        Route::get('export/{format}', [ProxyClassController::class, 'export'])->name('export');
        Route::post('bulk', [ProxyClassController::class, 'bulk'])->name('bulk');
        Route::post('{id}/restore', [ProxyClassController::class, 'restore'])->whereNumber('id')->name('restore');
        Route::delete('{id}/force', [ProxyClassController::class, 'forceDestroy'])->whereNumber('id')->name('force');

        Route::get('/', [ProxyClassController::class, 'index'])->name('index');
        Route::get('{proxy}', [ProxyClassController::class, 'show'])->whereNumber('proxy')->name('show');
        Route::get('{proxy}/edit', [ProxyClassController::class, 'edit'])->whereNumber('proxy')->name('edit');
        Route::put('{proxy}', [ProxyClassController::class, 'update'])->whereNumber('proxy')->name('update');
        Route::delete('{proxy}', [ProxyClassController::class, 'destroy'])->whereNumber('proxy')->name('destroy');
        Route::post('{proxy}/cancel', [ProxyClassController::class, 'cancel'])->whereNumber('proxy')->name('cancel');
        Route::post('{proxy}/taken', [ProxyClassController::class, 'taken'])->whereNumber('proxy')->name('taken');
    });
});
