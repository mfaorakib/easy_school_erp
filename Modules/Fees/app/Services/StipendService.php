<?php

namespace Modules\Fees\Services;

use App\Core\Support\Context;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\AcademicCore\Models\StudentRecord;
use Modules\Accounting\Services\AccountingService;
use Modules\Fees\Models\StipendAward;
use Modules\Fees\Models\StipendDisbursement;
use Modules\Fees\Models\StipendProgram;

/**
 * Stipend / scholarship disbursement (the government upobritti, trust funds,
 * the school's own awards).
 *
 * The distinction this rests on: a FeeDiscount makes a bill SMALLER, a stipend
 * is money PAID OUT. Only the second has to be reported back to whoever funded
 * it — "who received how much, from which programme, when" — which is precisely
 * what attaching a discount could never answer.
 *
 * Every disbursement posts into Accounting as an expense through the same
 * idempotent (source_module, source_id) path fee collection uses for income, so
 * stipend money never bypasses the school's books.
 */
class StipendService
{
    public function __construct(private readonly AccountingService $accounting) {}

    /** Award a programme to one student for the active year (idempotent per student+year). */
    public function award(StipendProgram $program, int $studentId, array $data = []): StipendAward
    {
        $yearId = $data['academic_year_id'] ?? Context::academicYearId();

        // allYears() so an award that exists in ANOTHER year doesn't hide behind
        // the active-year scope and then collide with the unique index.
        $existing = StipendAward::allYears()
            ->where('stipend_program_id', $program->id)
            ->where('student_id', $studentId)
            ->where('academic_year_id', $yearId)
            ->first();

        if ($existing) {
            $existing->update(array_filter([
                'amount'        => $data['amount'] ?? null,
                'payee_name'    => $data['payee_name'] ?? null,
                'payee_account' => $data['payee_account'] ?? null,
                'payee_method'  => $data['payee_method'] ?? null,
                'status'        => $data['status'] ?? null,
                'note'          => $data['note'] ?? null,
            ], fn ($v) => $v !== null));

            return $existing;
        }

        return StipendAward::create([
            'stipend_program_id' => $program->id,
            'student_id'         => $studentId,
            'academic_year_id'   => $yearId,
            'amount'             => $data['amount'] ?? null,
            'awarded_on'         => $data['awarded_on'] ?? now()->toDateString(),
            'payee_name'         => $data['payee_name'] ?? null,
            'payee_account'      => $data['payee_account'] ?? null,
            'payee_method'       => $data['payee_method'] ?? null,
            'status'             => $data['status'] ?? StipendAward::STATUS_ACTIVE,
            'note'               => $data['note'] ?? null,
            'awarded_by'         => Auth::id(),
        ]);
    }

    /**
     * Award a programme to every live student of a class/section — how a school
     * actually enrols a government stipend list. Returns how many were newly
     * awarded (an already-awarded student is left alone, so re-running is safe).
     */
    public function awardToClass(StipendProgram $program, ?int $classId = null, ?int $sectionId = null): int
    {
        $records = StudentRecord::live()
            ->when($classId, fn ($q) => $q->where('class_id', $classId))
            ->when($sectionId, fn ($q) => $q->where('section_id', $sectionId))
            ->get();

        $yearId = Context::academicYearId();
        $count = 0;

        foreach ($records as $record) {
            $exists = StipendAward::allYears()
                ->where('stipend_program_id', $program->id)
                ->where('student_id', $record->student_id)
                ->where('academic_year_id', $yearId)
                ->exists();

            if ($exists) {
                continue;
            }

            $this->award($program, $record->student_id);
            $count++;
        }

        return $count;
    }

    /**
     * Record one instalment actually paid to a student.
     *
     * The duplicate guard mirrors FeeService::collect(): the same award, amount
     * and period recorded twice is a double-submitted form, not two real
     * payments — a stipend period is paid once by definition.
     */
    public function disburse(StipendAward $award, array $data): StipendDisbursement
    {
        $amount = round((float) ($data['amount'] ?? $award->instalmentAmount()), 2);

        if ($amount <= 0) {
            throw ValidationException::withMessages([
                'amount' => 'Disbursement amount must be greater than zero.',
            ]);
        }

        if ($award->status !== StipendAward::STATUS_ACTIVE) {
            throw ValidationException::withMessages([
                'amount' => "This award is {$award->status} and cannot be paid.",
            ]);
        }

        return DB::transaction(function () use ($award, $data, $amount) {
            $period = trim((string) ($data['period'] ?? ''));

            $duplicate = StipendDisbursement::where('stipend_award_id', $award->id)
                ->where('amount', $amount)
                ->when(
                    $period !== '',
                    fn ($q) => $q->where('period', $period),
                    fn ($q) => $q->whereDate('paid_on', $data['paid_on'] ?? now()->toDateString()),
                )
                ->first();

            if ($duplicate) {
                return $duplicate;
            }

            $disbursement = StipendDisbursement::create([
                'stipend_award_id' => $award->id,
                'amount'           => $amount,
                'paid_on'          => $data['paid_on'] ?? now()->toDateString(),
                'period'           => $period !== '' ? $period : null,
                'method'           => $data['method'] ?? 'cash',
                'reference'        => $data['reference'] ?? null,
                'note'             => $data['note'] ?? null,
                'paid_by'          => Auth::id(),
            ]);

            // Money leaving the school is an expense, even when the school is
            // only passing a government grant through — otherwise the books
            // show the grant arriving and never leaving.
            $this->accounting->postFromSource(
                'stipend',
                $disbursement->id,
                'expense',
                'Stipends & Scholarships',
                $amount,
                $disbursement->paid_on->toDateString(),
                'Stipend — '.($award->program?->name ?? 'programme').' — '.($award->student?->full_name ?? 'student'),
            );

            return $disbursement;
        });
    }

    /**
     * "Who received how much, from which programme, when" — the report a funder
     * asks for. Filters are all optional so the same query backs the screen and
     * any export.
     *
     * @return array{rows: \Illuminate\Support\Collection, total: float, students: int}
     */
    public function report(array $filters = []): array
    {
        $rows = StipendDisbursement::query()
            ->with(['award.program', 'award.student', 'payer'])
            ->when(
                ! empty($filters['program_id']),
                fn ($q) => $q->whereHas('award', fn ($a) => $a->where('stipend_program_id', $filters['program_id'])),
            )
            ->when(
                ! empty($filters['student_id']),
                fn ($q) => $q->whereHas('award', fn ($a) => $a->where('student_id', $filters['student_id'])),
            )
            ->when(! empty($filters['from']), fn ($q) => $q->where('paid_on', '>=', $filters['from']))
            ->when(! empty($filters['to']), fn ($q) => $q->where('paid_on', '<=', $filters['to']))
            ->when(
                ! empty($filters['source']),
                fn ($q) => $q->whereHas('award.program', fn ($p) => $p->where('source', $filters['source'])),
            )
            ->orderByDesc('paid_on')
            ->orderByDesc('id')
            ->get();

        return [
            'rows'     => $rows,
            'total'    => round((float) $rows->sum('amount'), 2),
            'students' => $rows->pluck('award.student_id')->filter()->unique()->count(),
        ];
    }
}
