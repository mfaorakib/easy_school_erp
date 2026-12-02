<?php

namespace Modules\GuardianPortal\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Modules\GuardianPortal\Services\GuardianPortalService;
use Modules\Homework\Models\Homework;
use Modules\Homework\Models\HomeworkStudent;

/**
 * Homework set for one child's class, with how each piece has been marked.
 *
 * Teachers could create homework but nothing showed it to the families it was
 * set for. As with every specific-student screen in this portal, the id in the
 * URL is checked with assertOwnsChild() before anything is read.
 */
class PortalHomeworkController extends Controller
{
    public function __construct(private readonly GuardianPortalService $portal) {}

    public function index(Request $request)
    {
        $student = $this->portal->assertOwnsChild($request->user(), (int) $request->route('student'));
        $record = $student->liveRecord()->first();

        $homework = $record
            ? Homework::where('class_id', $record->class_id)
                ->where('section_id', $record->section_id)
                ->with(['subject', 'teacher'])
                ->orderByDesc('submission_date')
                ->orderByDesc('id')
                ->paginate(15)
                ->withQueryString()
            : collect();

        $marked = HomeworkStudent::where('student_id', $student->id)
            ->whereIn('homework_id', $homework->pluck('id'))
            ->get()
            ->keyBy('homework_id');

        return view('guardianportal::homework', compact('student', 'homework', 'marked'));
    }
}
