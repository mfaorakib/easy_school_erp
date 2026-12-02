<?php

use Illuminate\Support\Facades\Route;
use Modules\FrontOffice\Http\Controllers\CallLogController;
use Modules\FrontOffice\Http\Controllers\ComplaintController;
use Modules\FrontOffice\Http\Controllers\ComplaintTypeController;
use Modules\FrontOffice\Http\Controllers\EnquiryController;
use Modules\FrontOffice\Http\Controllers\PostalController;
use Modules\FrontOffice\Http\Controllers\VisitorController;

Route::middleware('auth')->prefix('front-office')->name('frontoffice.')->group(function () {
    // Admission enquiries + follow-ups
    Route::trashRoutes('enquiries', EnquiryController::class, 'enquiries');
    Route::resource('enquiries', EnquiryController::class)->parameters(['enquiries' => 'enquiry']);
    Route::post('enquiries/{enquiry}/followups', [EnquiryController::class, 'addFollowup'])->name('enquiries.followups.add');

    // Visitor book
    Route::trashRoutes('visitors', VisitorController::class, 'visitors');
    Route::resource('visitors', VisitorController::class)->parameters(['visitors' => 'visitor']);
    Route::post('visitors/{visitor}/checkout', [VisitorController::class, 'checkout'])->name('visitors.checkout');

    // Postal dispatch/receive
    Route::trashRoutes('postal', PostalController::class, 'postal');
    Route::get('postal/{postal}/attachment', [PostalController::class, 'attachment'])->withTrashed()->name('postal.attachment');
    Route::resource('postal', PostalController::class)->parameters(['postal' => 'postal']);

    // Complaints + types
    Route::trashRoutes('complaint-types', ComplaintTypeController::class, 'complaintTypes');
    Route::resource('complaint-types', ComplaintTypeController::class)
        ->parameters(['complaint-types' => 'complaintType'])->names('complaintTypes');
    Route::trashRoutes('complaints', ComplaintController::class, 'complaints');
    Route::get('complaints/{complaint}/attachment', [ComplaintController::class, 'attachment'])->withTrashed()->name('complaints.attachment');
    Route::resource('complaints', ComplaintController::class)->parameters(['complaints' => 'complaint']);

    // Phone call log
    Route::trashRoutes('call-logs', CallLogController::class, 'callLogs');
    Route::resource('call-logs', CallLogController::class)
        ->parameters(['call-logs' => 'callLog'])->names('callLogs');
});
