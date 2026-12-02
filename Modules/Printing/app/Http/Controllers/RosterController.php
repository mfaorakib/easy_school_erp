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

/** Student list / class roster: class + section (or every section), with the columns the user ticks. */
class RosterController extends Controller implements HasMiddleware
{
    use RendersSheet;

    /** The columns a roster can carry, in print order. Photo is opt-in. */
    public const COLUMNS = ['serial', 'roll', 'name', 'admission_no', 'gender', 'dob', 'guardian_name', 'guardian_phone', 'photo'];

    public static function middleware(): array
    {
        return [new Middleware('permission:printing.use')];
    }

    public function index()
    {
        return view('printing::forms.roster', [
            'classes' => SchoolClass::active()->orderBy('name')->pluck('name', 'id'),
            'sections' => Section::active()->orderBy('name')->pluck('name', 'id'),
            'columns' => collect(self::COLUMNS)->mapWithKeys(fn ($c) => [$c => __('p2.col_'.$c)])->all(),
            'defaultColumns' => array_values(array_diff(self::COLUMNS, ['photo'])),
        ]);
    }

    public function generate(Request $request, SheetService $sheets)
    {
        $all = $request->boolean('all_sections');

        $request->validate([
            'class_id' => ['required', 'integer', 'exists:classes,id'],
            'section_id' => [Rule::requiredIf(! $all), 'nullable', 'integer', 'exists:sections,id'],
            'columns' => ['required', 'array', 'min:1', 'max:'.count(self::COLUMNS)],
            'columns.*' => ['string', Rule::in(self::COLUMNS)],
        ]);

        $data = $sheets->roster($request->integer('class_id'), $all ? null : $request->integer('section_id'));
        // Canonical order, whatever order the browser posted the ticks in.
        $data['columns'] = array_values(array_intersect(self::COLUMNS, $request->input('columns')));
        $data['all_sections'] = $all;

        return $this->renderSheet($request, 'printing::sheets.roster', $data, __('p2.roster_title'), 'student-list.pdf', 'P', 'printing.roster');
    }
}
