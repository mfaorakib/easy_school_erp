<?php

use Illuminate\Support\Facades\Route;
use Modules\Transport\Http\Controllers\RouteController;
use Modules\Transport\Http\Controllers\RouteVehicleController;
use Modules\Transport\Http\Controllers\StudentTransportController;
use Modules\Transport\Http\Controllers\VehicleController;

Route::middleware('auth')->prefix('transport')->name('transport.')->group(function () {
    Route::trashRoutes('routes', RouteController::class, 'routes');
    Route::resource('routes', RouteController::class)->parameters(['routes' => 'route']);

    Route::trashRoutes('vehicles', VehicleController::class, 'vehicles');
    Route::resource('vehicles', VehicleController::class)->parameters(['vehicles' => 'vehicle']);

    // Which vehicles serve which route. The rows are routes, the assignment is the pivot.
    Route::get('assign-vehicles', [RouteVehicleController::class, 'index'])->name('assign-vehicles.index');
    Route::get('assign-vehicles/create', [RouteVehicleController::class, 'create'])->name('assign-vehicles.create');
    Route::post('assign-vehicles', [RouteVehicleController::class, 'store'])->name('assign-vehicles.store');
    Route::get('assign-vehicles/{transportRoute}/edit', [RouteVehicleController::class, 'edit'])->name('assign-vehicles.edit');
    Route::put('assign-vehicles/{transportRoute}', [RouteVehicleController::class, 'update'])->name('assign-vehicles.update');
    Route::delete('assign-vehicles/{transportRoute}', [RouteVehicleController::class, 'destroy'])->name('assign-vehicles.destroy');

    // A student's route + vehicle for the active year.
    Route::post('students/unassign', [StudentTransportController::class, 'unassign'])->name('students.unassign');
    Route::trashRoutes('students', StudentTransportController::class, 'students');
    Route::resource('students', StudentTransportController::class)->parameters(['students' => 'assignment']);
});
