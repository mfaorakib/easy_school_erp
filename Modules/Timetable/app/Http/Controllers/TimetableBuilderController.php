<?php

namespace Modules\Timetable\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\AcademicCore\Models\Subject;
use Modules\HumanResource\Models\Staff;
use Modules\Timetable\Models\ClassPeriod;
use Modules\Timetable\Models\Classroom;
use Modules\Timetable\Models\TimetableEntry;
use Modules\Timetable\Services\TimetableService;

class TimetableBuilderController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:timetable.view', only: ['edit']),
            new Middleware('permission:timetable.edit', only: ['update']),
        ];
    }

    public function edit(Request $request, TimetableService $timetable)
    {
        $classId = $request->integer('class_id') ?: null;
        $sectionId = $request->integer('section_id') ?: null;

        $grid = ($classId && $sectionId) ? $timetable->classGrid($classId, $sectionId) : null;
        $clashes = ($classId && $sectionId) ? $timetable->clashesFor($classId, $sectionId) : [];

        return view('timetable::builder', compact('classId', 'sectionId', 'grid', 'clashes') + [
            'classes' => SchoolClass::active()->orderBy('name')->get(),
            'sections' => Section::active()->orderBy('name')->get(),
            'subjects' => Subject::active()->orderBy('name')->get(),
            'teachers' => Staff::where('is_active', true)->orderBy('full_name')->get(),
            'rooms' => Classroom::active()->orderBy('room_no')->get(),
        ]);
    }

    public function update(Request $request, TimetableService $timetable)
    {
        $request->validate([
            'class_id' => ['required', 'integer', Rule::exists('classes', 'id')->whereNull('deleted_at')],
            'section_id' => ['required', 'integer', Rule::exists('sections', 'id')->whereNull('deleted_at')],
            'entries' => ['array'],
            'entries.*' => ['array'],
            'entries.*.*' => ['array'],
            'entries.*.*.subject_id' => ['nullable', 'integer', Rule::exists('subjects', 'id')->whereNull('deleted_at')],
            'entries.*.*.teacher_id' => ['nullable', 'integer', Rule::exists('staff', 'id')->whereNull('deleted_at')],
            'entries.*.*.classroom_id' => ['nullable', 'integer', Rule::exists('classrooms', 'id')->whereNull('deleted_at')],
        ]);

        $entries = (array) $request->input('entries', []);

        // The grid is keyed by period id and day name; an unknown key is a tampered post (it
        // would also overflow the day column), so refuse it rather than save it.
        $periods = ClassPeriod::pluck('id')->map(fn ($id) => (string) $id)->all();
        foreach ($entries as $periodId => $days) {
            if (! in_array((string) $periodId, $periods, true) || array_diff(array_keys($days), TimetableEntry::DAYS)) {
                throw ValidationException::withMessages(['entries' => __('a5.timetable_bad_slot')]);
            }
        }

        foreach ($entries as $periodId => $days) {
            foreach ($days as $day => $cell) {
                $timetable->setEntry(
                    (int) $request->class_id,
                    (int) $request->section_id,
                    $day,
                    (int) $periodId,
                    [
                        'subject_id' => $cell['subject_id'] ?? null,
                        'teacher_id' => $cell['teacher_id'] ?? null,
                        'classroom_id' => $cell['classroom_id'] ?? null,
                    ]
                );
            }
        }

        return redirect()
            ->route('timetable.builder', ['class_id' => $request->class_id, 'section_id' => $request->section_id])
            ->with('status', 'Timetable saved.');
    }
}
