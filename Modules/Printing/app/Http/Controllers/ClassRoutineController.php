<?php

namespace Modules\Printing\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\Printing\Http\Controllers\Concerns\RendersSheet;
use Modules\Printing\Services\SheetService;

/** A class + section's weekly timetable; "all sections" prints one page per section. */
class ClassRoutineController extends Controller implements HasMiddleware
{
    use RendersSheet;

    public static function middleware(): array
    {
        return [new Middleware('permission:printing.use')];
    }

    public function index()
    {
        return view('printing::forms.class_routine', [
            'classes' => SchoolClass::active()->orderBy('name')->pluck('name', 'id'),
            'sections' => Section::active()->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function generate(Request $request, SheetService $sheets)
    {
        $all = $request->boolean('all_sections');

        $request->validate([
            'class_id' => ['required', 'integer', 'exists:classes,id'],
            'section_id' => [Rule::requiredIf(! $all), 'nullable', 'integer', 'exists:sections,id'],
        ]);

        $data = $sheets->classRoutines($request->integer('class_id'), $all ? null : $request->integer('section_id'));

        return $this->renderSheet($request, 'printing::sheets.class_routine', $data, __('p2.class_routine_title'), 'class-routine.pdf', 'L', 'printing.class_routine');
    }
}
