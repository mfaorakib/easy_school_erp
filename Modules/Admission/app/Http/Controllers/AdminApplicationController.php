<?php

namespace Modules\Admission\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\Admission\Models\AdmissionApplication;

class AdminApplicationController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:admission.view'),
        ];
    }

    public function index(Request $request)
    {
        $status = $request->get('status');
        $applications = AdmissionApplication::with('desiredClass')
            ->when($status, fn ($q) => $q->where('status', $status))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('admission::applications.index', compact('applications', 'status'));
    }

    public function show(AdmissionApplication $application)
    {
        $application->load(['desiredClass', 'desiredSection', 'gender', 'reviewer', 'student', 'documents.type']);
        $classes = SchoolClass::active()->orderBy('name')->get();
        $sections = Section::active()->orderBy('name')->get();

        return view('admission::applications.show', compact('application', 'classes', 'sections'));
    }

    public function print(AdmissionApplication $application)
    {
        abort_unless($application->status === AdmissionApplication::STATUS_CONFIRMED, 404);

        $application->load(['gender', 'reviewer', 'student.liveRecord.schoolClass', 'student.liveRecord.section']);
        $record = optional($application->student?->liveRecord)->first();

        return view('admission::print.confirmation', compact('application', 'record'));
    }
}
