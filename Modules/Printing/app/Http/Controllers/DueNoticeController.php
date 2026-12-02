<?php

namespace Modules\Printing\Http\Controllers;

use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\AcademicCore\Models\StudentRecord;
use Modules\Fees\Services\FeeService;
use Modules\Printing\Http\Controllers\Concerns\RendersSheet;
use Modules\Printing\Services\SheetService;

/**
 * Fee due notices: one printed notice per student who owes money. Reads the fees ledger only.
 *
 * The picker lists a page of the chosen class/section's students (with what each owes) to tick;
 * the "print every owing student" shortcut takes the whole section, the whole class or - with no
 * class chosen - every class, up to SheetService::CAP notices.
 */
class DueNoticeController extends Controller implements HasMiddleware
{
    use RendersSheet;

    /** Lines of itemised dues that fit a notice when three share a page. */
    private const COMPACT_LINES = 4;

    public static function middleware(): array
    {
        return [new Middleware('permission:printing.use')];
    }

    public function index(Request $request, FeeService $fees)
    {
        $classId = $request->integer('class_id') ?: null;
        $sectionId = $request->integer('section_id') ?: null;

        // A page of students to tick - never a whole school at once.
        $records = StudentRecord::live()
            ->with('student')
            ->when(! $classId && ! $sectionId, fn ($q) => $q->whereRaw('1 = 0'))
            ->when($classId, fn ($q) => $q->where('class_id', $classId))
            ->when($sectionId, fn ($q) => $q->where('section_id', $sectionId))
            ->tap(fn ($q) => TableQuery::search($q, $request, ['student.full_name', 'student.admission_no']))
            ->orderBy('class_id')->orderBy('section_id')->orderBy('roll_no')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('printing::forms.due_notices', [
            'records' => $records,
            'dues' => $fees->totalDueFor($records->pluck('student_id')->filter()->all()),
            'classId' => $classId,
            'sectionId' => $sectionId,
            'classes' => SchoolClass::active()->orderBy('name')->pluck('name', 'id'),
            'sections' => Section::active()->orderBy('name')->pluck('name', 'id'),
            'cap' => SheetService::CAP,
        ]);
    }

    public function generate(Request $request, SheetService $sheets)
    {
        $request->validate([
            'holder_ids' => ['required_without:all', 'array', 'min:1', 'max:'.SheetService::CAP],
            'holder_ids.*' => ['integer'],
            'class_id' => ['nullable', 'integer', 'exists:classes,id'],
            'section_id' => ['nullable', 'integer', 'exists:sections,id'],
            'due_by' => ['nullable', 'date', 'after_or_equal:today', 'before:'.now()->addYears(2)->toDateString()],
            'min_due' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'layout' => ['required', 'in:1,3'],
        ]);

        $all = $request->boolean('all');
        $layout = (int) $request->input('layout');

        $data = $sheets->dueNotices(
            $all ? null : array_map('intval', $request->input('holder_ids', [])),
            $all ? ($request->integer('class_id') ?: null) : null,
            $all ? ($request->integer('section_id') ?: null) : null,
            (float) $request->input('min_due', 0),
            $layout === 3 ? self::COMPACT_LINES : 0,
        );

        $data['layout'] = $layout;
        $data['due_by'] = $request->filled('due_by') ? Carbon::parse($request->input('due_by')) : null;
        $data['today'] = now();

        return $this->renderSheet($request, 'printing::sheets.due_notices', $data, __('p2.due_notices_title'), 'fee-due-notices.pdf', 'P', 'printing.due_notices');
    }
}
