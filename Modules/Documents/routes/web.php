<?php

use Illuminate\Support\Facades\Route;
use Modules\Documents\Http\Controllers\CertificateController;
use Modules\Documents\Http\Controllers\CertificateTemplateController;
use Modules\Documents\Http\Controllers\IdCardController;
use Modules\Documents\Http\Controllers\IdCardTemplateController;

Route::middleware('auth')->prefix('documents')->name('documents.')->group(function () {
    // Templates: list (Active | Trash), view, add, edit, delete / restore / delete forever.
    Route::trashRoutes('id-card-templates', IdCardTemplateController::class, 'idCardTemplates');
    Route::resource('id-card-templates', IdCardTemplateController::class)
        ->parameters(['id-card-templates' => 'idCardTemplate'])->names('idCardTemplates');
    // Registered BEFORE the resource below: a literal segment sharing a
    // prefix with a resource's {param} route MUST come first, or the
    // resource's wildcard greedily matches "preview" as the id and 404s via
    // failed model binding (see easyschool-staff-portal-done.md for the same
    // class of bug). POST *and* PUT: the Preview button lives inside the
    // same <form> as the real Update action, so on an edit page it carries
    // that form's spoofed _method=PUT hidden field too — Laravel reinterprets
    // the submission as PUT before routing, regardless of which button was
    // actually clicked.
    Route::match(['post', 'put'], 'certificate-templates/preview', [CertificateTemplateController::class, 'preview'])->name('certificateTemplates.preview');
    Route::trashRoutes('certificate-templates', CertificateTemplateController::class, 'certificateTemplates');
    Route::resource('certificate-templates', CertificateTemplateController::class)
        ->parameters(['certificate-templates' => 'certificateTemplate'])->names('certificateTemplates');

    // ID card generation (Agent C). /create has no page of its own (generating happens on the
    // index screen), so it goes there instead of a 404 (QA item M-11).
    Route::get('id-cards', [IdCardController::class, 'index'])->name('idCards.index');
    Route::get('id-cards/create', [IdCardController::class, 'create'])->name('idCards.create');
    Route::post('id-cards/generate', [IdCardController::class, 'generate'])->name('idCards.generate');
    Route::get('id-cards/history/{log}', [IdCardController::class, 'replay'])->name('idCards.replay');

    // Certificate generation (Agent D)
    Route::get('certificates', [CertificateController::class, 'index'])->name('certificates.index');
    Route::get('certificates/create', [CertificateController::class, 'create'])->name('certificates.create');
    Route::post('certificates/generate', [CertificateController::class, 'generate'])->name('certificates.generate');
    Route::get('certificates/history/{log}', [CertificateController::class, 'replay'])->name('certificates.replay');
});
