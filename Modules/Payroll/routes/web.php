<?php

use Illuminate\Support\Facades\Route;
use Modules\Payroll\Http\Controllers\GenerateController;
use Modules\Payroll\Http\Controllers\PayrollReportController;
use Modules\Payroll\Http\Controllers\PayslipController;
use Modules\Payroll\Http\Controllers\SalaryAdvanceController;
use Modules\Payroll\Http\Controllers\SalaryTemplateController;
use Modules\Payroll\Http\Controllers\StaffSalaryController;

Route::middleware('auth')->prefix('payroll')->name('payroll.')->group(function () {
    // Salary templates + components. The trash routes (restore / force / bulk) come BEFORE
    // the resource so "bulk" is not read as an id.
    Route::trashRoutes('templates', SalaryTemplateController::class, 'templates');
    Route::resource('templates', SalaryTemplateController::class)->parameters(['templates' => 'template']);
    Route::post('templates/{template}/components', [SalaryTemplateController::class, 'addComponent'])->name('templates.components.add');
    Route::delete('components/{component}', [SalaryTemplateController::class, 'removeComponent'])->name('templates.components.remove');

    // Staff salary assignment + payroll generation
    Route::trashRoutes('staff-salaries', StaffSalaryController::class, 'staff');
    Route::resource('staff-salaries', StaffSalaryController::class)
        ->parameters(['staff-salaries' => 'staffSalary'])->names('staff');
    Route::get('generate', [GenerateController::class, 'create'])->name('generate.create');
    Route::post('generate', [GenerateController::class, 'store'])->name('generate.store');

    // Payslips. Bulk bank/cash payment run + printable bank advice list for a period —
    // these literal paths MUST be registered before payslips/{payslip} below,
    // or "bank-advice"/"bulk-pay" gets swallowed as a {payslip} id and 404s.
    Route::trashRoutes('payslips', PayslipController::class, 'payslips');
    Route::post('payslips/bulk-pay', [PayslipController::class, 'bulkPay'])->name('payslips.bulkPay');
    Route::get('payslips/bank-advice', [PayslipController::class, 'bankAdvice'])->name('payslips.bankAdvice');
    // Bulk payslip printing (P3): the ticked rows (POST) or everything the list's filters match (GET); ?format=pdf for a PDF.
    Route::match(['get', 'post'], 'payslips/print', \Modules\Payroll\Http\Controllers\PayslipPrintController::class)->name('payslips.print');
    Route::post('payslips/{payslip}/pay', [PayslipController::class, 'markPaid'])->name('payslips.pay');
    Route::resource('payslips', PayslipController::class)->only(['index', 'show', 'edit', 'update', 'destroy'])
        ->parameters(['payslips' => 'payslip']);

    // Salary advances — admin review (staff request these from the Staff Portal)
    Route::trashRoutes('advances', SalaryAdvanceController::class, 'advances');
    Route::post('advances/{advance}/review', [SalaryAdvanceController::class, 'review'])->name('advances.review');
    Route::resource('advances', SalaryAdvanceController::class)->except(['create', 'store'])
        ->parameters(['advances' => 'advance']);

    // Extra-duty pay (exam duty, proxy classes, notebook checks, extra classes, overtime, bonuses) + its rate card and reports.
    // Literal paths BEFORE the resource so "report" / "export" are never read as a row id.
    Route::get('extras/export/{format}', [\Modules\Payroll\Http\Controllers\ExtraPaymentController::class, 'export'])->name('extras.export');
    Route::get('extras/report', [\Modules\Payroll\Http\Controllers\ExtraPayReportController::class, 'report'])->name('extras.report');
    Route::get('extras/report/export/{format}', [\Modules\Payroll\Http\Controllers\ExtraPayReportController::class, 'reportExport'])->name('extras.report.export');
    Route::get('extras/statement/{staff}', [\Modules\Payroll\Http\Controllers\ExtraPayReportController::class, 'statement'])->whereNumber('staff')->name('extras.statement');
    Route::trashRoutes('extras', \Modules\Payroll\Http\Controllers\ExtraPaymentController::class, 'extras');
    Route::post('extras/{extra}/pay', [\Modules\Payroll\Http\Controllers\ExtraPaymentController::class, 'pay'])->whereNumber('extra')->name('extras.pay');
    Route::post('extras/{extra}/cancel', [\Modules\Payroll\Http\Controllers\ExtraPaymentController::class, 'cancel'])->whereNumber('extra')->name('extras.cancel');
    Route::post('extras/{extra}/to-payslip', [\Modules\Payroll\Http\Controllers\ExtraPaymentController::class, 'toPayslip'])->whereNumber('extra')->name('extras.toPayslip');
    Route::resource('extras', \Modules\Payroll\Http\Controllers\ExtraPaymentController::class)->parameters(['extras' => 'extra']);
    Route::get('extra-rates', [\Modules\Payroll\Http\Controllers\ExtraRateController::class, 'edit'])->name('extra-rates.edit');
    Route::put('extra-rates', [\Modules\Payroll\Http\Controllers\ExtraRateController::class, 'update'])->name('extra-rates.update');

    // Summary report
    Route::get('summary', [PayrollReportController::class, 'summary'])->name('summary');
});
