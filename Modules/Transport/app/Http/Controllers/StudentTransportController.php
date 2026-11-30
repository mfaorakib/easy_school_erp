<?php

namespace Modules\Transport\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\AcademicCore\Models\Student;
use Modules\Transport\Models\StudentTransport;
use Modules\Transport\Models\TransportRoute;
use Modules\Transport\Models\Vehicle;
use Modules\Transport\Services\TransportService;
use RuntimeException;

class StudentTransportController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:transport.view', only: ['index']),
            new Middleware('permission:transport.edit', only: ['store', 'unassign']),
        ];
    }

    public function __construct(private readonly TransportService $service) {}

    public function index()
    {
        return view('transport::students.index', [
            'hasStudents' => Student::where('is_active', true)->exists(),
            'routes' => TransportRoute::where('is_active', true)->orderBy('name')->get(),
            'vehicles' => Vehicle::where('is_active', true)->orderBy('vehicle_no')->get(),
            'assignments' => StudentTransport::with(['student', 'route', 'vehicle'])->paginate(20),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'student_id' => ['required', 'exists:students,id'],
            'transport_route_id' => ['required', 'exists:transport_routes,id'],
            'vehicle_id' => ['nullable', 'exists:vehicles,id'],
        ]);

        try {
            $this->service->assignStudent(
                (int) $data['student_id'],
                (int) $data['transport_route_id'],
                isset($data['vehicle_id']) ? (int) $data['vehicle_id'] : null,
            );
        } catch (RuntimeException $e) {
            return redirect()->back()->withErrors($e->getMessage());
        }

        return redirect()->route('transport.students.index')->with('status', 'Student assigned.');
    }

    public function unassign(Request $request)
    {
        $data = $request->validate([
            'student_id' => ['required'],
        ]);

        $this->service->unassignStudent((int) $data['student_id']);

        return redirect()->back()->with('status', 'Removed.');
    }
}
