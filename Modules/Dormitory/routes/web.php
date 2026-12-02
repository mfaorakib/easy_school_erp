<?php

use Illuminate\Support\Facades\Route;
use Modules\Dormitory\Http\Controllers\DormitoryController;
use Modules\Dormitory\Http\Controllers\RoomController;
use Modules\Dormitory\Http\Controllers\RoomTypeController;
use Modules\Dormitory\Http\Controllers\StudentDormitoryController;

Route::middleware('auth')->prefix('dormitory')->name('dormitory.')->group(function () {
    Route::trashRoutes('dormitories', DormitoryController::class, 'dormitories');
    Route::resource('dormitories', DormitoryController::class)->parameters(['dormitories' => 'dormitory']);

    Route::trashRoutes('room-types', RoomTypeController::class, 'room-types');
    Route::resource('room-types', RoomTypeController::class)->parameters(['room-types' => 'roomType']);

    Route::trashRoutes('rooms', RoomController::class, 'rooms');
    Route::resource('rooms', RoomController::class)->parameters(['rooms' => 'room']);

    // A student's room for the active year.
    Route::post('students/unassign', [StudentDormitoryController::class, 'unassign'])->name('students.unassign');
    Route::trashRoutes('students', StudentDormitoryController::class, 'students');
    Route::resource('students', StudentDormitoryController::class)->parameters(['students' => 'allocation']);
});
