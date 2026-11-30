<?php

namespace Modules\GuardianPortal\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Modules\GuardianPortal\Services\GuardianPortalService;
use Modules\Timetable\Services\TimetableService;

/** The weekly class routine for one child's class and section. */
class PortalRoutineController extends Controller
{
    public function __construct(
        private readonly GuardianPortalService $portal,
        private readonly TimetableService $timetable,
    ) {}

    public function index(Request $request)
    {
        $student = $this->portal->assertOwnsChild($request->user(), (int) $request->route('student'));
        $record = $student->liveRecord()->first();

        $grid = $record ? $this->timetable->classGrid($record->class_id, $record->section_id) : null;

        return view('guardianportal::routine', compact('student', 'grid'));
    }
}
