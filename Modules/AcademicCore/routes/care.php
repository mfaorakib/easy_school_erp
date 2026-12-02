<?php

use Illuminate\Support\Facades\Route;
use Modules\AcademicCore\Http\Controllers\Care\ActivityController;
use Modules\AcademicCore\Http\Controllers\Care\ContactController;
use Modules\AcademicCore\Http\Controllers\Care\HealthProfileController;
use Modules\AcademicCore\Http\Controllers\Care\HealthVisitController;
use Modules\AcademicCore\Http\Controllers\Care\MeasurementController;
use Modules\AcademicCore\Http\Controllers\Care\MeetingController;
use Modules\AcademicCore\Http\Controllers\Care\PickupController;
use Modules\AcademicCore\Http\Controllers\Care\StudentCareController;
use Modules\AcademicCore\Http\Controllers\Care\VaccinationController;

/*
 * Student care: health, emergency contacts and pickup, meetings and counselling, activities and awards.
 * Loaded from web.php, inside the same "web" middleware group.
 *
 *   academic.care.{kind}.index|bulk|restore|force   global lists (all students, or ?student_id=), with Trash
 *   academic.care.{visits,meetings,activities,contacts}.export   CSV / Excel / PDF
 *   academic.students.care.index                    one student's whole care file
 *   academic.students.care.{kind}.create|store|show|edit|update|destroy   nested under the student
 */
Route::middleware('auth')->prefix('academic')->name('academic.')->group(function () {
    $kinds = [
        'visits' => HealthVisitController::class,
        'meetings' => MeetingController::class,
        'activities' => ActivityController::class,
        'contacts' => ContactController::class,
        'vaccinations' => VaccinationController::class,
        'measurements' => MeasurementController::class,
        'pickups' => PickupController::class,
    ];

    Route::get('care/add/{kind}', [StudentCareController::class, 'choose'])->name('care.add');

    foreach ($kinds as $key => $controller) {
        if (in_array($key, ['visits', 'meetings', 'activities', 'contacts'], true)) {
            Route::get("care/{$key}/export/{format}", [$controller, 'export'])->name("care.{$key}.export");
        }

        // The trash routes first, so "bulk" is never read as an id.
        Route::trashRoutes("care/{$key}", $controller, "care.{$key}");
        Route::get("care/{$key}", [$controller, 'index'])->name("care.{$key}.index");
    }

    Route::prefix('students/{student}/care')->name('students.care.')->group(function () use ($kinds) {
        Route::get('/', [StudentCareController::class, 'index'])->name('index');

        Route::get('health/edit', [HealthProfileController::class, 'edit'])->name('health.edit');
        Route::put('health', [HealthProfileController::class, 'update'])->name('health.update');
        Route::delete('health', [HealthProfileController::class, 'destroy'])->name('health.destroy');

        Route::post('contacts/from-guardian', [ContactController::class, 'fromGuardian'])->name('contacts.from-guardian');
        Route::post('meetings/{record}/follow-up', [MeetingController::class, 'followUp'])->name('meetings.follow-up');

        foreach ($kinds as $key => $controller) {
            Route::resource($key, $controller)->except(['index'])->parameters([$key => 'record']);
        }
    });
});
