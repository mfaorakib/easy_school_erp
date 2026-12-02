<?php

namespace Modules\Timetable\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\HumanResource\Models\Staff;
use Modules\Timetable\Services\ProxyService;
use Modules\Timetable\Services\TimetableService;

class RoutineController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:timetable.view'),
        ];
    }

    /** With ?date= the grid becomes that week's EFFECTIVE routine: slots a substitute took are marked. */
    public function classRoutine(Request $request, TimetableService $timetable, ProxyService $proxies)
    {
        $classId = $request->integer('class_id') ?: null;
        $sectionId = $request->integer('section_id') ?: null;
        $date = $proxies->parseDate($request->query('date'));

        $grid = ($classId && $sectionId) ? $timetable->classGrid($classId, $sectionId) : null;
        if ($grid && $date) {
            $grid = $proxies->overlayClassWeek($grid, $classId, $sectionId, $date);
        }

        return view('timetable::routine', compact('classId', 'sectionId', 'grid', 'date') + [
            'classes' => SchoolClass::active()->orderBy('name')->get(),
            'sections' => Section::active()->orderBy('name')->get(),
        ]);
    }

    /** With ?date= the grid becomes that week's EFFECTIVE routine: slots someone else covered, plus the proxy periods this teacher took. */
    public function teacherRoutine(Request $request, TimetableService $timetable, ProxyService $proxies)
    {
        $teacherId = $request->integer('teacher_id') ?: null;
        $date = $proxies->parseDate($request->query('date'));

        $grid = $teacherId ? $timetable->teacherGrid($teacherId) : null;
        if ($grid && $date) {
            $grid = $proxies->overlayTeacherWeek($grid, $teacherId, $date);
        }

        return view('timetable::teacher', compact('teacherId', 'grid', 'date') + [
            'teachers' => Staff::where('is_active', true)->orderBy('full_name')->get(),
        ]);
    }
}
