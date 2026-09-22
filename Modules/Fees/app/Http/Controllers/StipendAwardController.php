<?php

namespace Modules\Fees\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\AcademicCore\Models\Student;
use Modules\Fees\Models\StipendAward;
use Modules\Fees\Models\StipendProgram;
use Modules\Fees\Services\StipendService;

/**
 * Who is on a stipend, and recording the money actually paid to them.
 */
class StipendAwardController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:stipends.view', only: ['index', 'show']),
            new Middleware('permission:stipends.manage', only: ['store', 'awardClass', 'update', 'destroy']),
            new Middleware('permission:stipends.disburse', only: ['disburse']),
        ];
    }

    public function __construct(private readonly StipendService $service) {}

    public function index(Request $request)
    {
        $programId = $request->integer('program_id') ?: null;
        $classId   = $request->integer('class_id') ?: null;

        $awards = StipendAward::with(['program', 'student', 'disbursements'])
            ->when($programId, fn ($q) => $q->where('stipend_program_id', $programId))
            ->when($classId, fn ($q) => $q->whereHas(
                'student.liveRecord',
                fn ($r) => $r->where('class_id', $classId)
            ))
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('fees::stipends.awards.index', [
            'awards'    => $awards,
            'programs'  => StipendProgram::active()->orderBy('name')->get(),
            'classes'   => SchoolClass::active()->orderBy('name')->get(),
            'sections'  => Section::active()->orderBy('name')->get(),
            'programId' => $programId,
            'classId'   => $classId,
        ]);
    }

    /** Award a programme to one student. */
    public function store(Request $request)
    {
        $data = $request->validate([
            'stipend_program_id' => ['required', 'integer', 'exists:stipend_programs,id'],
            'student_id'         => ['required', 'integer', 'exists:students,id'],
            'amount'             => ['nullable', 'numeric', 'min:0'],
            'awarded_on'         => ['nullable', 'date', 'before_or_equal:today'],
            'payee_name'         => ['nullable', 'string', 'max:150'],
            'payee_account'      => ['nullable', 'string', 'max:60'],
            'payee_method'       => ['nullable', 'string', 'max:30'],
            'note'               => ['nullable', 'string', 'max:500'],
        ]);

        $program = StipendProgram::findOrFail($data['stipend_program_id']);
        $this->service->award($program, (int) $data['student_id'], $data);

        return back()->with('status', 'Stipend awarded.');
    }

    /** Award a programme to a whole class/section at once (a government list). */
    public function awardClass(Request $request)
    {
        $data = $request->validate([
            'stipend_program_id' => ['required', 'integer', 'exists:stipend_programs,id'],
            'class_id'           => ['nullable', 'integer', 'exists:classes,id'],
            'section_id'         => ['nullable', 'integer', 'exists:sections,id'],
        ]);

        $program = StipendProgram::findOrFail($data['stipend_program_id']);
        $count = $this->service->awardToClass($program, $data['class_id'] ?? null, $data['section_id'] ?? null);

        return back()->with('status', "Awarded to {$count} new student(s).");
    }

    public function show(StipendAward $award)
    {
        $award->load(['program', 'student', 'disbursements.payer', 'awarder']);

        return view('fees::stipends.awards.show', compact('award'));
    }

    public function update(Request $request, StipendAward $award)
    {
        $data = $request->validate([
            'amount'        => ['nullable', 'numeric', 'min:0'],
            'payee_name'    => ['nullable', 'string', 'max:150'],
            'payee_account' => ['nullable', 'string', 'max:60'],
            'payee_method'  => ['nullable', 'string', 'max:30'],
            'status'        => ['required', 'in:active,suspended,ended'],
            'note'          => ['nullable', 'string', 'max:500'],
        ]);

        $award->update($data);

        return back()->with('status', 'Award updated.');
    }

    /** Record one instalment paid to this student. */
    public function disburse(Request $request, StipendAward $award)
    {
        $data = $request->validate([
            'amount'    => ['nullable', 'numeric', 'min:0.01'],
            // Money already handed over, so it cannot be dated in the future.
            'paid_on'   => ['required', 'date', 'before_or_equal:today'],
            'period'    => ['nullable', 'string', 'max:40'],
            'method'    => ['required', 'string', 'max:30'],
            'reference' => ['nullable', 'string', 'max:100'],
            'note'      => ['nullable', 'string', 'max:500'],
        ]);

        $this->service->disburse($award, $data);

        return back()->with('status', 'Disbursement recorded.');
    }

    public function destroy(StipendAward $award)
    {
        // Paid money must stay auditable; end the award rather than erase it.
        if ($award->disbursements()->exists()) {
            return back()->withErrors([
                'award' => 'This award has payments recorded and cannot be deleted. Set its status to "ended" instead.',
            ]);
        }

        $award->delete();

        return back()->with('status', 'Award removed.');
    }

    /** Student picker for the "award one student" form. */
    public function students(Request $request)
    {
        $q = trim((string) $request->get('q'));

        return Student::where('is_active', true)
            ->when($q !== '', fn ($w) => $w->where(
                fn ($w2) => $w2->where('full_name', 'like', "%$q%")->orWhere('admission_no', $q)
            ))
            ->limit(20)
            ->get(['id', 'full_name', 'admission_no']);
    }
}
