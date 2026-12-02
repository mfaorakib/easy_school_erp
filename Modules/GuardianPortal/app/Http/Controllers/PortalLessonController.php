<?php

namespace Modules\GuardianPortal\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Modules\GuardianPortal\Services\GuardianPortalService;
use Modules\Lesson\Models\Lesson;

/** The lesson plans taught to one child's class, with how far each has got. */
class PortalLessonController extends Controller
{
    public function __construct(private readonly GuardianPortalService $portal) {}

    public function index(Request $request)
    {
        $student = $this->portal->assertOwnsChild($request->user(), (int) $request->route('student'));
        $record = $student->liveRecord()->first();

        $lessons = $record
            ? Lesson::where('class_id', $record->class_id)
                ->where('section_id', $record->section_id)
                ->with(['subject', 'teacher', 'topics'])
                ->orderByDesc('lesson_date')
                ->orderByDesc('id')
                ->paginate(10)
                ->withQueryString()
            : collect();

        return view('guardianportal::lessons', compact('student', 'lessons'));
    }
}
