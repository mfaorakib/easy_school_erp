<?php

use Illuminate\Support\Facades\Route;
use Modules\Leave\Http\Controllers\ApplicationController;
use Modules\Leave\Http\Controllers\ApprovalController;
use Modules\Leave\Http\Controllers\EvaluationController;
use Modules\Leave\Http\Controllers\LeaveTypeController;
use Modules\Leave\Http\Controllers\ShiftController;
use Modules\Leave\Http\Controllers\StudentLeaveController;

Route::middleware('auth')->prefix('leave')->name('leave.')->group(function () {
    // Leave types
    Route::trashRoutes('types', LeaveTypeController::class, 'types');
    Route::resource('types', LeaveTypeController::class)->parameters(['types' => 'type']);

    // Staff leave applications (the applicant's own; admins see everyone's)
    Route::trashRoutes('applications', ApplicationController::class, 'applications');
    Route::resource('applications', ApplicationController::class)->parameters(['applications' => 'application']);

    // Approvals + balance
    Route::get('approvals', [ApprovalController::class, 'index'])->name('approvals.index');
    Route::get('approvals/{application}', [ApprovalController::class, 'show'])->name('approvals.show');
    Route::post('approvals/{application}/review', [ApprovalController::class, 'review'])->name('approvals.review');
    Route::get('balance', [ApprovalController::class, 'balance'])->name('balance');

    // Teacher evaluation
    Route::trashRoutes('evaluations', EvaluationController::class, 'evaluations');
    Route::resource('evaluations', EvaluationController::class)->parameters(['evaluations' => 'evaluation']);

    // Shifts + assignment. The literal "assign-shifts" paths do not clash with shifts/{shift}.
    Route::get('assign-shifts', [ShiftController::class, 'assignIndex'])->name('shifts.assign');
    Route::get('assign-shifts/{staff}', [ShiftController::class, 'assignEdit'])->name('shifts.assign.edit');
    Route::post('assign-shifts', [ShiftController::class, 'assign'])->name('shifts.assign.store');
    Route::delete('assign-shifts/{staff}', [ShiftController::class, 'unassign'])->name('shifts.assign.destroy');
    Route::trashRoutes('shifts', ShiftController::class, 'shifts');
    Route::resource('shifts', ShiftController::class)->parameters(['shifts' => 'shift']);

    // Student leave/absence requests — admin review (separate from staff leave above)
    Route::trashRoutes('student-applications', StudentLeaveController::class, 'student');
    Route::get('student-applications', [StudentLeaveController::class, 'index'])->name('student.index');
    Route::get('student-applications/{application}', [StudentLeaveController::class, 'show'])->name('student.show');
    Route::get('student-applications/{application}/edit', [StudentLeaveController::class, 'edit'])->name('student.edit');
    Route::put('student-applications/{application}', [StudentLeaveController::class, 'update'])->name('student.update');
    Route::delete('student-applications/{application}', [StudentLeaveController::class, 'destroy'])->name('student.destroy');
    Route::post('student-applications/{application}/review', [StudentLeaveController::class, 'review'])->name('student.review');
});
