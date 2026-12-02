<?php

namespace Modules\Fees\Services;

use App\Core\Support\Context;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\AcademicCore\Models\StudentRecord;
use Modules\Accounting\Models\AccountTransaction;
use Modules\Accounting\Services\AccountingService;
use Modules\Fees\Models\StipendAward;
use Modules\Fees\Models\StipendDisbursement;
use Modules\Fees\Models\StipendProgram;
use Modules\Fees\Support\PaymentChannel;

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
 * stipend money never bypasses the school's books. Voiding a disbursement takes
 * that expense out again (and Restore puts it back).
 */
class StipendService
{
    public function __construct(private readonly AccountingService $accounting) {}

    /** Award a programme to one student for the active year (idempotent per student+year). */
    public function award(StipendProgram $program, int $studentId, array $data = []): StipendAward
    {
        $yearId = $data['academic_year_id'] ?? Context::academicYearId();

        // allYears() so an award that exists in ANOTHER year doesn't hide behind
        // the active-year scope and then collide with the unique index; withTrashed()
        // because a revoked (trashed) award still holds that unique index.
        $existing = StipendAward::allYears()->withTrashed()
            ->where('stipend_program_id', $program->id)
            ->where('student_id', $studentId)
            ->where('academic_year_id', $yearId)
            ->first();

        if ($existing) {
            if ($existing->trashed()) {
                $existing->restore();
            }
            $existing->update(array_filter([
                'amount' => $data['amount'] ?? null,
                'payee_name' => $data['payee_name'] ?? null,
                'payee_account' => $data['payee_account'] ?? null,
                'payee_method' => $data['payee_method'] ?? null,
                'status' => $data['status'] ?? null,
                'note' => $data['note'] ?? null,
            ], fn ($v) => $v !== null));

            return $existing;
        }

        return StipendAward::create([
            'stipend_program_id' => $program->id,
            'student_id' => $studentId,
            'academic_year_id' => $yearId,
            'amount' => $data['amount'] ?? null,
            'awarded_on' => $data['awarded_on'] ?? now()->toDateString(),
            'payee_name' => $data['payee_name'] ?? null,
            'payee_account' => $data['payee_account'] ?? null,
            'payee_method' => $data['payee_method'] ?? null,
            'status' => $data['status'] ?? StipendAward::STATUS_ACTIVE,
            'note' => $data['note'] ?? null,
            'awarded_by' => Auth::id(),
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
     * Guards (QA ST-A):
     *  - a disbursement may not exceed the award's instalment amount (a 300
     *    instalment could be "paid" as 99,999 and the books took it);
     *  - the SAME form token arriving twice is a double-click and returns the first
     *    row, but a second payment for a period that is already paid is REFUSED
     *    with a message (it used to be dropped silently while saying "recorded");
     *  - the expense it posts is reversible: voiding the disbursement takes it out
     *    of the books again (see voidDisbursement()).
     */
    public function disburse(StipendAward $award, array $data): StipendDisbursement
    {
        $amount = round((float) ($data['amount'] ?? $award->instalmentAmount()), 2);
        $key = trim((string) ($data['idempotency_key'] ?? ''));
        $key = $key !== '' ? mb_substr($key, 0, 64) : null;

        if ($key !== null && ($seen = StipendDisbursement::withTrashed()->where('idempotency_key', $key)->first())) {
            return $seen;
        }

        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => __('a4.stp_amount_positive')]);
        }

        $ceiling = $award->instalmentAmount();
        if ($ceiling > 0 && $amount > $ceiling) {
            throw ValidationException::withMessages([
                'amount' => __('a4.stp_over_instalment', ['max' => number_format($ceiling, 2)]),
            ]);
        }

        if ($award->status !== StipendAward::STATUS_ACTIVE) {
            throw ValidationException::withMessages([
                'amount' => __('a4.stp_award_not_active', ['status' => $award->status]),
            ]);
        }

        return DB::transaction(function () use ($award, $data, $amount, $key) {
            $period = trim((string) ($data['period'] ?? ''));

            if ($period !== '') {
                $paid = StipendDisbursement::where('stipend_award_id', $award->id)->where('period', $period)->first();
                if ($paid) {
                    throw ValidationException::withMessages([
                        'period' => __('a4.stp_period_paid', [
                            'period' => $period,
                            'amount' => number_format((float) $paid->amount, 2),
                            'date' => $paid->paid_on?->format('d M Y'),
                        ]),
                    ]);
                }
            }

            $disbursement = StipendDisbursement::create([
                'stipend_award_id' => $award->id,
                'amount' => $amount,
                'paid_on' => $data['paid_on'] ?? now()->toDateString(),
                'period' => $period !== '' ? $period : null,
                'method' => $data['method'] ?? 'cash',
                'reference' => $data['reference'] ?? null,
                'note' => $data['note'] ?? null,
                'paid_by' => Auth::id(),
                'idempotency_key' => $key,
            ]);

            $this->post($disbursement, $award);

            return $disbursement;
        });
    }

    /** Money leaving the school is an expense, even when it only passes a government grant through. */
    private function post(StipendDisbursement $disbursement, StipendAward $award): void
    {
        $this->accounting->postFromSource(
            'stipend',
            $disbursement->id,
            'expense',
            'Stipends & Scholarships',
            (float) $disbursement->amount,
            $disbursement->paid_on->toDateString(),
            'Stipend — '.($award->program?->name ?? 'programme').' — '.($award->student?->full_name ?? 'student'),
        );
    }

    /**
     * Void a disbursement (a wrong entry): it stops counting towards what the
     * student was paid and the expense it auto-posted leaves the books (see the
     * StipendDisbursement model events). The row is kept, with the reason, and
     * Restore puts both back.
     */
    public function voidDisbursement(StipendDisbursement $disbursement, string $reason): void
    {
        DB::transaction(function () use ($disbursement, $reason) {
            $disbursement->forceFill(['void_reason' => mb_substr($reason, 0, 255)])->save();
            $disbursement->delete();
        });
    }

    /** Model-event hook: the disbursement was voided — its expense leaves the books. */
    public function onVoided(StipendDisbursement $disbursement): void
    {
        AccountTransaction::allYears()
            ->where('source_module', 'stipend')->where('source_id', $disbursement->id)->get()
            ->each->delete();
    }

    /** Model-event hook (before restore): the award must still exist and the period must not have been paid again meanwhile. */
    public function assertRestorable(StipendDisbursement $disbursement): void
    {
        if (! StipendAward::allYears()->find($disbursement->stipend_award_id)) {
            throw PaymentChannel::inUse(__('a4.stp_award_gone'));
        }

        if ($disbursement->period && StipendDisbursement::where('stipend_award_id', $disbursement->stipend_award_id)
            ->where('period', $disbursement->period)->exists()) {
            throw PaymentChannel::inUse(__('a4.stp_restore_clash', ['period' => $disbursement->period]));
        }
    }

    /** Model-event hook (after restore): the expense is re-applied. */
    public function onRestored(StipendDisbursement $disbursement): void
    {
        $txns = AccountTransaction::allYears()->onlyTrashed()
            ->where('source_module', 'stipend')->where('source_id', $disbursement->id)->get();

        if ($txns->isNotEmpty()) {
            $txns->each->restore();
        } else {
            $award = StipendAward::allYears()->with(['program', 'student'])->find($disbursement->stipend_award_id);
            if ($award) {
                $this->post($disbursement, $award);
            }
        }
    }

    /**
     * "Who received how much, from which programme, when" — the report a funder
     * asks for. Filters are all optional so the same query backs the screen and
     * any export.
     *
     * @return array{rows: Collection, total: float, students: int}
     */
    public function report(array $filters = []): array
    {
        $rows = $this->reportQuery($filters)->get();

        return [
            'rows' => $rows,
            'total' => round((float) $rows->sum('amount'), 2),
            'students' => $rows->pluck('award.student_id')->filter()->unique()->count(),
        ];
    }

    /** The report's rows as a query, so the screen can paginate while the totals stay whole. */
    public function reportQuery(array $filters = []): \Illuminate\Database\Eloquent\Builder
    {
        return StipendDisbursement::query()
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
            ->orderByDesc('id');
    }
}
