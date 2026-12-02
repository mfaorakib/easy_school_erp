<?php

use Illuminate\Support\Facades\Route;
use Modules\Fees\Http\Controllers\FeeAdjustmentController;
use Modules\Fees\Http\Controllers\FeeAssignController;
use Modules\Fees\Http\Controllers\FeeAssignmentController;
use Modules\Fees\Http\Controllers\FeeCarryForwardController;
use Modules\Fees\Http\Controllers\FeeCollectController;
use Modules\Fees\Http\Controllers\FeeDiscountController;
use Modules\Fees\Http\Controllers\FeeGroupController;
use Modules\Fees\Http\Controllers\FeeMasterController;
use Modules\Fees\Http\Controllers\FeePaymentController;
use Modules\Fees\Http\Controllers\FeePaymentIntentController;
use Modules\Fees\Http\Controllers\FeePaymentReceiptController;
use Modules\Fees\Http\Controllers\FeeReceiptTemplateController;
use Modules\Fees\Http\Controllers\FeeReminderController;
use Modules\Fees\Http\Controllers\FeeRefundController;
use Modules\Fees\Http\Controllers\FeeRuleController;
use Modules\Fees\Http\Controllers\FeeTypeController;
use Modules\Fees\Http\Controllers\StipendAwardController;
use Modules\Fees\Http\Controllers\StipendDisbursementController;
use Modules\Fees\Http\Controllers\StipendProgramController;
use Modules\Fees\Http\Controllers\StipendReportController;
use Modules\Fees\Http\Controllers\StudentFineController;

Route::middleware('auth')->prefix('fees')->name('fees.')->group(function () {
    // Fee structure: groups, types, discounts and the fee itself (group + type + class + amount).
    Route::trashRoutes('groups', FeeGroupController::class, 'groups');
    Route::resource('groups', FeeGroupController::class)->parameters(['groups' => 'group']);
    Route::trashRoutes('types', FeeTypeController::class, 'types');
    Route::resource('types', FeeTypeController::class)->parameters(['types' => 'type']);
    Route::trashRoutes('discounts', FeeDiscountController::class, 'discounts');
    Route::resource('discounts', FeeDiscountController::class)->parameters(['discounts' => 'discount']);
    Route::trashRoutes('masters', FeeMasterController::class, 'masters');
    Route::resource('masters', FeeMasterController::class)->parameters(['masters' => 'master']);

    // Assigning a fee to students, and the list of what every student has been assigned.
    Route::get('assign', [FeeAssignController::class, 'index'])->name('assign.index');
    Route::post('assign', [FeeAssignController::class, 'store'])->name('assign.store');
    Route::trashRoutes('assignments', FeeAssignmentController::class, 'assignments');
    Route::get('assignments', [FeeAssignmentController::class, 'index'])->name('assignments.index');
    Route::delete('assignments/{assignment}', [FeeAssignmentController::class, 'destroy'])->name('assignments.destroy');

    // Automatic fee reminders: the rules, who is due one now, and a "send now".
    Route::get('reminders', [FeeReminderController::class, 'edit'])->name('reminders.edit');
    Route::put('reminders', [FeeReminderController::class, 'update'])->name('reminders.update');
    Route::post('reminders/send', [FeeReminderController::class, 'send'])->name('reminders.send');

    // Year-end: carry what students still owe into the new year as a real fee.
    Route::get('carry-forward', [FeeCarryForwardController::class, 'index'])->name('carry.index');
    Route::post('carry-forward', [FeeCarryForwardController::class, 'store'])->name('carry.store');

    Route::get('collect', [FeeCollectController::class, 'index'])->name('collect.index');
    Route::post('collect', [FeeCollectController::class, 'collect'])->name('collect.pay');

    // Discount / waiver / scholarship adjustments on one student's assignment (Agent 1)
    Route::post('assignments/{assignment}/discounts', [FeeAdjustmentController::class, 'attach'])->name('assignments.discounts.attach');
    Route::delete('assignments/{assignment}/discounts/{discount}', [FeeAdjustmentController::class, 'detach'])->name('assignments.discounts.detach');

    /*
     * Stipends / scholarships — money PAID OUT to students (the government
     * upobritti, trust funds, school awards), as opposed to fee discounts which
     * only reduce what a student owes. Kept inside the Fees module because it is
     * the same staff and the same ledger, but with its own permissions.
     */
    Route::prefix('stipends')->name('stipends.')->group(function () {
        Route::trashRoutes('programs', StipendProgramController::class, 'programs');
        Route::resource('programs', StipendProgramController::class)->parameters(['programs' => 'program']);

        Route::trashRoutes('awards', StipendAwardController::class, 'awards');
        Route::get('awards', [StipendAwardController::class, 'index'])->name('awards.index');
        Route::post('awards', [StipendAwardController::class, 'store'])->name('awards.store');
        Route::post('awards/class', [StipendAwardController::class, 'awardClass'])->name('awards.class');
        Route::get('awards/students', [StipendAwardController::class, 'students'])->name('awards.students');
        Route::get('awards/{award}', [StipendAwardController::class, 'show'])->name('awards.show');
        Route::get('awards/{award}/edit', [StipendAwardController::class, 'edit'])->name('awards.edit');
        Route::put('awards/{award}', [StipendAwardController::class, 'update'])->name('awards.update');
        Route::delete('awards/{award}', [StipendAwardController::class, 'destroy'])->name('awards.destroy');
        Route::post('awards/{award}/disburse', [StipendAwardController::class, 'disburse'])->name('awards.disburse');

        // A payment made to a student is a ledger row: "delete" voids it (and its expense), Restore re-applies it.
        Route::trashRoutes('disbursements', StipendDisbursementController::class, 'disbursements');
        Route::delete('disbursements/{disbursement}', [StipendDisbursementController::class, 'destroy'])->name('disbursements.destroy');

        Route::get('report', [StipendReportController::class, 'index'])->name('report');
        Route::get('report/export/{format}', [StipendReportController::class, 'export'])->name('report.export');
    });

    // Online-payment intents awaiting manual (cash/bank/unintegrated mobile banking) confirmation (Agent 5)
    Route::trashRoutes('intents', FeePaymentIntentController::class, 'intents');
    Route::get('intents', [FeePaymentIntentController::class, 'index'])->name('intents.index');
    Route::get('intents/{intent}', [FeePaymentIntentController::class, 'show'])->name('intents.show');
    Route::delete('intents/{intent}', [FeePaymentIntentController::class, 'destroy'])->name('intents.destroy');
    Route::post('intents/{intent}/confirm', [FeePaymentIntentController::class, 'confirm'])->name('intents.confirm');
    Route::post('intents/{intent}/reject', [FeePaymentIntentController::class, 'reject'])->name('intents.reject');

    // Receipts: the list of every payment collected, and the printable receipt for each (Agent 5).
    Route::trashRoutes('payments', FeePaymentController::class, 'payments');
    Route::get('payments', [FeePaymentController::class, 'index'])->name('payments.index');
    Route::delete('payments/{payment}', [FeePaymentController::class, 'destroy'])->name('payments.destroy');
    Route::get('payments/{payment}/receipt', [FeePaymentReceiptController::class, 'show'])->name('payments.receipt');

    // Fee rules: school-wide switches (Automatic late fines — off by default, fines are imposed on specific students instead).
    Route::get('rules', [FeeRuleController::class, 'edit'])->name('rules.edit');
    Route::put('rules', [FeeRuleController::class, 'update'])->name('rules.update');

    // Receipt look-and-feel: logo, accent color, font, footer note, signature line.
    Route::get('receipt-template', [FeeReceiptTemplateController::class, 'edit'])->name('receiptTemplate.edit');
    Route::put('receipt-template', [FeeReceiptTemplateController::class, 'update'])->name('receiptTemplate.update');
    Route::match(['post', 'put'], 'receipt-template/preview', [FeeReceiptTemplateController::class, 'preview'])->name('receiptTemplate.preview');

    // Refund part or all of an already-collected payment — posts a linked accounting adjustment, never edits the payment itself.
    Route::post('payments/{payment}/refund', [FeeRefundController::class, 'store'])->name('payments.refund');

    // Ad-hoc, one-off student fines (disciplinary/other) — separate from the structured Fee Group/Type/Master/Assignment hierarchy.
    Route::trashRoutes('fines', StudentFineController::class, 'fines');
    Route::get('fines', [StudentFineController::class, 'index'])->name('fines.index');
    Route::post('fines', [StudentFineController::class, 'store'])->name('fines.store');
    Route::get('fines/{fine}', [StudentFineController::class, 'show'])->name('fines.show');
    Route::get('fines/{fine}/edit', [StudentFineController::class, 'edit'])->name('fines.edit');
    Route::put('fines/{fine}', [StudentFineController::class, 'update'])->name('fines.update');
    Route::delete('fines/{fine}', [StudentFineController::class, 'destroy'])->name('fines.destroy');
    Route::post('fines/{fine}/collect', [StudentFineController::class, 'collect'])->name('fines.collect');
    Route::post('fines/{fine}/waive', [StudentFineController::class, 'waive'])->name('fines.waive');
    Route::get('fines/{fine}/receipt', [StudentFineController::class, 'receipt'])->name('fines.receipt');

    // Bulk receipt printing (P3): the ticked rows (POST), everything the list's filters match, or one student's receipts (GET).
    // One receipt per page or two per A4 page; ?format=pdf for a PDF. Guarded by fees.view in the controller.
    Route::match(['get', 'post'], 'payments/receipts/print', \Modules\Fees\Http\Controllers\FeeReceiptPrintController::class)->name('payments.receipts.print');
});
