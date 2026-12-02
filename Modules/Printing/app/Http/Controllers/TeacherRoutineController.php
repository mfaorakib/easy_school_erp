<?php

namespace Modules\Printing\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Modules\HumanResource\Models\Staff;
use Modules\Printing\Http\Controllers\Concerns\RendersSheet;
use Modules\Printing\Services\SheetService;

/** One teacher's weekly timetable; "all teachers" prints one page per teacher. */
class TeacherRoutineController extends Controller implements HasMiddleware
{
    use RendersSheet;

    public static function middleware(): array
    {
        return [new Middleware('permission:printing.use')];
    }

    public function index()
    {
        return view('printing::forms.teacher_routine', [
            'teachers' => Staff::teachers()->orderBy('full_name')->get()
                ->mapWithKeys(fn ($t) => [$t->id => $t->displayName().($t->staff_no ? ' ('.$t->staff_no.')' : '')])->all(),
        ]);
    }

    public function generate(Request $request, SheetService $sheets)
    {
        $all = $request->boolean('all_teachers');

        $request->validate([
            'staff_id' => [Rule::requiredIf(! $all), 'nullable', 'integer', 'exists:staff,id'],
        ]);

        $data = $sheets->teacherRoutines($all ? null : $request->integer('staff_id'));

        return $this->renderSheet($request, 'printing::sheets.teacher_routine', $data, __('p2.teacher_routine_title'), 'teacher-routine.pdf', 'L', 'printing.teacher_routine');
    }
}
