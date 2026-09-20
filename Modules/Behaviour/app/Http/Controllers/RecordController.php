<?php

namespace Modules\Behaviour\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\AcademicCore\Models\Student;
use Modules\Behaviour\Models\BehaviourRecord;
use Modules\Behaviour\Models\BehaviourType;
use Modules\Behaviour\Services\BehaviourService;

class RecordController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:behaviour.view', only: ['index']),
            new Middleware('permission:behaviour.create', only: ['store']),
            new Middleware('permission:behaviour.delete', only: ['destroy']),
        ];
    }

    public function __construct(private readonly BehaviourService $service) {}

    public function index()
    {
        return view('behaviour::records.index', [
            'hasStudents' => Student::where('is_active', true)->exists(),
            'types'    => BehaviourType::active()->orderBy('title')->get(),
            'records'  => BehaviourRecord::with(['student.liveRecord.schoolClass', 'student.liveRecord.section', 'type'])
                ->latest('incident_date')->latest('id')->paginate(20),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'student_id'        => ['required', 'exists:students,id'],
            'behaviour_type_id' => ['required', 'exists:behaviour_types,id'],
            // A record of something that already happened — a future date is a typo.
            'incident_date'     => ['required', 'date', 'before_or_equal:today'],
            'comment'           => ['nullable', 'string', 'max:255'],
        ]);

        $this->service->record(
            (int) $data['student_id'],
            (int) $data['behaviour_type_id'],
            $data['incident_date'],
            $data['comment'] ?? null,
        );

        return redirect()->route('behaviour.records.index')->with('status', 'Behaviour recorded.');
    }

    public function destroy(BehaviourRecord $record)
    {
        $record->delete();

        return redirect()->back()->with('status', 'Removed.');
    }
}
