<?php

namespace Modules\Printing\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\Printing\Http\Controllers\Concerns\RendersSheet;
use Modules\Printing\Services\SheetService;

/** Monthly attendance register: blank (fill by hand) or filled from the real attendance records. */
class AttendanceSheetController extends Controller implements HasMiddleware
{
    use RendersSheet;

    public static function middleware(): array
    {
        return [new Middleware('permission:printing.use')];
    }

    public function index()
    {
        return view('printing::forms.attendance', [
            'classes' => SchoolClass::active()->orderBy('name')->pluck('name', 'id'),
            'sections' => Section::active()->orderBy('name')->pluck('name', 'id'),
            'modes' => ['blank' => __('p2.mode_blank'), 'filled' => __('p2.mode_filled')],
            'thisMonth' => now()->format('Y-m'),
        ]);
    }

    public function generate(Request $request, SheetService $sheets)
    {
        $request->validate([
            'class_id' => ['required', 'integer', 'exists:classes,id'],
            'section_id' => ['required', 'integer', 'exists:sections,id'],
            'month' => ['bail', 'required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/', function ($attribute, $value, $fail) {
                $m = Carbon::createFromFormat('!Y-m', (string) $value);
                if ($m->year < 2000 || $m->gt(now()->addYears(2))) {
                    $fail(__('p2.month_range'));
                }
            }],
            'mode' => ['required', 'in:blank,filled'],
        ]);

        $data = $sheets->attendanceSheet(
            $request->integer('class_id'),
            $request->integer('section_id'),
            (string) $request->input('month'),
            $request->input('mode') === 'filled',
        );

        return $this->renderSheet($request, 'printing::sheets.attendance', $data, __('p2.attendance_title'), 'attendance-'.$request->input('month').'.pdf', 'L', 'printing.attendance_sheet');
    }
}
