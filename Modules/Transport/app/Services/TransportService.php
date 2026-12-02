<?php

namespace Modules\Transport\Services;

use App\Core\Support\Context;
use Illuminate\Support\Facades\DB;
use Modules\Transport\Models\StudentTransport;
use Modules\Transport\Models\Vehicle;
use RuntimeException;

/**
 * Transport assignment. A student has at most one route+vehicle per academic
 * year (upserted). Vehicle→route links are managed via the route's pivot.
 */
class TransportService
{
    public function assignStudent(int $studentId, int $routeId, ?int $vehicleId = null): StudentTransport
    {
        $yearId = Context::academicYearId();

        // Counting seats and taking one must happen under the vehicle's row
        // lock, or two students can be given the last seat at the same moment.
        return DB::transaction(function () use ($studentId, $routeId, $vehicleId, $yearId) {
            if ($vehicleId !== null) {
                $vehicle = Vehicle::lockForUpdate()->findOrFail($vehicleId);

                $alreadyOnIt = StudentTransport::where('student_id', $studentId)
                    ->where('academic_year_id', $yearId)
                    ->where('vehicle_id', $vehicleId)->exists();

                $taken = StudentTransport::where('vehicle_id', $vehicleId)->where('academic_year_id', $yearId)->count();

                if (! $alreadyOnIt && $vehicle->capacity > 0 && $taken >= $vehicle->capacity) {
                    throw new RuntimeException(__('a8.vehicle_full', ['vehicle' => $vehicle->vehicle_no, 'capacity' => $vehicle->capacity]));
                }
            }

            // withTrashed(): unassigning only soft-deletes the row, and that
            // row still holds the (student, year) unique key — so a plain
            // updateOrCreate() tried to insert a second one and failed with a
            // 500 whenever a student was put back on transport after being
            // taken off it.
            $assignment = StudentTransport::withTrashed()->firstOrNew(['student_id' => $studentId, 'academic_year_id' => $yearId]);
            $assignment->fill(['transport_route_id' => $routeId, 'vehicle_id' => $vehicleId]);

            if ($assignment->trashed()) {
                $assignment->restore();
            }

            $assignment->save();

            return $assignment;
        });
    }

    public function unassignStudent(int $studentId): void
    {
        StudentTransport::where('student_id', $studentId)
            ->where('academic_year_id', Context::academicYearId())
            ->delete();
    }
}
