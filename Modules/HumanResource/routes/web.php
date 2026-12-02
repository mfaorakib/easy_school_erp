<?php

use Illuminate\Support\Facades\Route;
use Modules\HumanResource\Http\Controllers\DepartmentController;
use Modules\HumanResource\Http\Controllers\DesignationController;
use Modules\HumanResource\Http\Controllers\ResignationController;
use Modules\HumanResource\Http\Controllers\StaffController;

Route::middleware('auth')->prefix('hr')->name('hr.')->group(function () {
    // Registered BEFORE the resource below: a literal segment sharing a
    // prefix with a resource's {staff} route (e.g. staff/{staff}/edit) must
    // come first, or the wildcard could greedily match "export" as the id.
    Route::get('staff/export/{format}', [StaffController::class, 'export'])->name('staff.export');
    // Old address of the profile page — kept so bookmarks and printed links still work.
    Route::get('staff/{staff}/profile', [StaffController::class, 'profile'])->name('staff.profile');
    // The money side of the profile: a printable / PDF earnings statement for a chosen period, and a payslip of any session.
    Route::get('staff/{staff}/earnings/print', [\Modules\HumanResource\Http\Controllers\StaffEarningsController::class, 'statement'])->whereNumber('staff')->name('staff.earnings.print');
    Route::get('staff/{staff}/payslips/{payslip}', [\Modules\HumanResource\Http\Controllers\StaffEarningsController::class, 'payslip'])->whereNumber(['staff', 'payslip'])->name('staff.payslips.show');
    Route::trashRoutes('staff', StaffController::class, 'staff');
    Route::resource('staff', StaffController::class)->parameters(['staff' => 'staff']);

    Route::trashRoutes('designations', DesignationController::class, 'designations');
    Route::resource('designations', DesignationController::class);

    Route::trashRoutes('departments', DepartmentController::class, 'departments');
    Route::resource('departments', DepartmentController::class);

    // Resignation applications — staff submit these from the Staff Portal; HR files, edits and reviews them here.
    Route::trashRoutes('resignations', ResignationController::class, 'resignations');
    Route::post('resignations/{resignation}/review', [ResignationController::class, 'review'])->name('resignations.review');
    Route::resource('resignations', ResignationController::class)->parameters(['resignations' => 'resignation']);
});
