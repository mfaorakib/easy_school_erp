<?php

use Illuminate\Support\Facades\Route;
use Modules\AcademicCore\Http\Controllers\ClassController;
use Modules\AcademicCore\Http\Controllers\ClassTeacherController;
use Modules\AcademicCore\Http\Controllers\DocumentTypeController;
use Modules\AcademicCore\Http\Controllers\PromotionController;
use Modules\AcademicCore\Http\Controllers\SectionController;
use Modules\AcademicCore\Http\Controllers\StudentCategoryController;
use Modules\AcademicCore\Http\Controllers\StudentController;
use Modules\AcademicCore\Http\Controllers\StudentDocumentController;
use Modules\AcademicCore\Http\Controllers\StudentGroupController;
use Modules\AcademicCore\Http\Controllers\SubjectAssignmentController;
use Modules\AcademicCore\Http\Controllers\SubjectController;

Route::middleware('auth')->prefix('academic')->name('academic.')->group(function () {
    // Each resource: trash routes (restore / force / bulk) first, so "bulk" is never read as an id.
    Route::trashRoutes('classes', ClassController::class, 'classes');
    Route::resource('classes', ClassController::class)->parameters(['classes' => 'class']);

    Route::trashRoutes('sections', SectionController::class, 'sections');
    Route::resource('sections', SectionController::class);

    Route::trashRoutes('subjects', SubjectController::class, 'subjects');
    Route::resource('subjects', SubjectController::class);

    // Student categories / groups: the lists the admission form's dropdowns draw from.
    Route::trashRoutes('student-categories', StudentCategoryController::class, 'student-categories');
    Route::resource('student-categories', StudentCategoryController::class)->parameters(['student-categories' => 'id']);
    Route::trashRoutes('student-groups', StudentGroupController::class, 'student-groups');
    Route::resource('student-groups', StudentGroupController::class)->parameters(['student-groups' => 'id']);

    // Subject assignment: the matrix lives on the index page, so the "create" URL leads there (M-11).
    Route::get('subject-assignments/create', fn () => redirect()->route('academic.subject-assignments.index'))->name('subject-assignments.create');
    Route::trashRoutes('subject-assignments', SubjectAssignmentController::class, 'subject-assignments');
    Route::get('subject-assignments', [SubjectAssignmentController::class, 'index'])->name('subject-assignments.index');
    Route::post('subject-assignments', [SubjectAssignmentController::class, 'store'])->name('subject-assignments.store');
    Route::get('subject-assignments/{subjectAssignment}', [SubjectAssignmentController::class, 'show'])->name('subject-assignments.show');
    Route::delete('subject-assignments/{subjectAssignment}', [SubjectAssignmentController::class, 'destroy'])->name('subject-assignments.destroy');

    Route::trashRoutes('class-teachers', ClassTeacherController::class, 'class-teachers');
    Route::resource('class-teachers', ClassTeacherController::class)->parameters(['class-teachers' => 'classTeacher']);

    Route::get('students', [StudentController::class, 'index'])->name('students.index');
    Route::get('students/create', [StudentController::class, 'create'])->name('students.create');
    Route::post('students', [StudentController::class, 'store'])->name('students.store');
    // Registered BEFORE students/{student}: a literal segment sharing a
    // prefix with a resource's wildcard must come first, or the wildcard
    // greedily matches "export"/"edit" as the id and 404s via failed model binding.
    Route::get('students/export/{format}', [StudentController::class, 'export'])->name('students.export');
    Route::trashRoutes('students', StudentController::class, 'students');
    Route::post('students/{student}/status', [StudentController::class, 'toggleStatus'])->name('students.status');
    Route::get('students/{student}/edit', [StudentController::class, 'edit'])->name('students.edit');
    Route::put('students/{student}', [StudentController::class, 'update'])->name('students.update');
    Route::delete('students/{student}', [StudentController::class, 'destroy'])->name('students.destroy');
    Route::get('students/{student}', [StudentController::class, 'show'])
        ->middleware('permission:students.view')->name('students.show');

    Route::get('promotion', [PromotionController::class, 'create'])->name('promotion.create');
    Route::post('promotion', [PromotionController::class, 'store'])->name('promotion.store');
    Route::post('promotion/graduate', [PromotionController::class, 'graduate'])->name('promotion.graduate');
    Route::get('promotion/history', [PromotionController::class, 'history'])->name('promotion.history');
    Route::post('promotion/{promotion}/undo', [PromotionController::class, 'undo'])->name('promotion.undo');

    // Admin-configurable document catalog (drives the public admission form's dynamic upload fields)
    Route::trashRoutes('document-types', DocumentTypeController::class, 'document-types');
    Route::resource('document-types', DocumentTypeController::class)->parameters(['document-types' => 'documentType']);

    // Per-student document management (view what was submitted at admission + add more later)
    Route::trashRoutes('student-documents', StudentDocumentController::class, 'student-documents');
    Route::get('students/{student}/documents', [StudentDocumentController::class, 'index'])->name('students.documents.index');
    Route::post('students/{student}/documents', [StudentDocumentController::class, 'store'])->name('students.documents.store');
    Route::get('students/{student}/documents/{document}/file', [StudentDocumentController::class, 'file'])->name('students.documents.file');
    Route::delete('students/{student}/documents/{document}', [StudentDocumentController::class, 'destroy'])->name('students.documents.destroy');
});

// Student care: health, emergency contacts and pickup, meetings and counselling, activities and awards.
require __DIR__.'/care.php';

// Siblings / family fee statement, early-warning at-risk list, student timeline.
require __DIR__.'/p10.php';
