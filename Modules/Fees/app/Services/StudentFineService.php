<?php

namespace Modules\Fees\Services;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\AcademicCore\Models\Student;
use Modules\Accounting\Models\AccountTransaction;
use Modules\Accounting\Services\AccountingService;
use Modules\Fees\Models\StudentFine;
use Modules\Foundation\Services\SettingService;
use Modules\Foundation\Support\IdPattern;

/**
 * Ad-hoc, one-off student fines (disciplinary/other reasons) — deliberately
 * separate from FeeService's structured Fee Group/Type/Master/Assignment
 * hierarchy. Own receipt sequence/setting key (`fees.fine_receipt_format`),
 * never shares Fees' own `fees.receipt_format` sequence.
 *
 * Lifecycle: pending → collected (posts income) or waived (cancelled with a
 * reason). A pending fine can be edited; deleting (voiding) a collected one takes
 * its income out of the books again and Restore puts it back.
 */
class StudentFineService
{
    private const DEFAULT_RECEIPT_FORMAT = 'FINE-{YYYY}-{SEQ:5}';

    public function __construct(
        private readonly SettingService $settings,
        private readonly AccountingService $accounting,
    ) {}

    /** The next formatted receipt number for a student fine (own pattern/sequence, not Fees' own). */
    public function generateReceiptNo(): string
    {
        $pattern = $this->settings->get('fees.fine_receipt_format', self::DEFAULT_RECEIPT_FORMAT);
        $seq = StudentFine::withTrashed()->allYears()->whereNotNull('receipt_no')->count() + 1;

        do {
            $no = IdPattern::format($pattern, (int) date('Y'), $seq++);
        } while (StudentFine::withTrashed()->allYears()->where('receipt_no', $no)->exists());

        return $no;
    }

    /**
     * Record a new fine against a student (not yet collected). `$reference` is the optional free-text
     * "who recommended it" (a teacher, a guardian, anyone); the acting user is stored as `imposed_by`.
     */
    public function impose(Student $student, string $reason, float $amount, ?string $date = null, ?string $reference = null): StudentFine
    {
        return StudentFine::create([
            'student_id' => $student->id,
            'receipt_no' => $this->generateReceiptNo(),
            'reason' => $reason,
            'amount' => $amount,
            'fine_date' => $date ?? now()->toDateString(),
            'imposed_by' => Auth::id(),
            'reference_name' => $this->cleanReference($reference),
        ]);
    }

    /** The free-text "who recommended it" note: trimmed, empty = none, capped at the column size. */
    public function cleanReference(?string $reference): ?string
    {
        $reference = trim((string) $reference);

        return $reference === '' ? null : mb_substr($reference, 0, 150);
    }

    /**
     * Collect a previously imposed fine and post it into Accounting as real
     * income — dated the day it is collected (not the day it was imposed, which a
     * typo could put in the future). Idempotent via AccountingService::postFromSource(),
     * but also guarded here directly so a re-collect attempt gets a clear error.
     */
    public function collect(StudentFine $fine): ?AccountTransaction
    {
        if ($fine->waived_at) {
            throw new \RuntimeException(__('a4.fine_is_waived'));
        }
        if ($fine->is_collected) {
            throw new \RuntimeException('This fine has already been collected.');
        }

        return DB::transaction(function () use ($fine) {
            $this->accounting->postFromSource(
                'student_fine',
                $fine->id,
                'income',
                'Student Fines',
                (float) $fine->amount,
                now()->toDateString(),
                'Student fine — '.$fine->reason.' ('.$fine->student->full_name.')',
            );

            $fine->update(['is_collected' => true, 'collected_at' => now()]);

            return $this->accounting->transactionFor('student_fine', $fine->id);
        });
    }

    /**
     * Cancel a pending fine without collecting it, keeping the record, the reason, the person who
     * recommended the waiver (its own reference — a fine can be imposed on one person's word and waived
     * on another's) and who waived it.
     */
    public function waive(StudentFine $fine, string $reason, ?string $reference = null): void
    {
        if ($fine->is_collected) {
            throw new \RuntimeException(__('a4.fine_already_collected'));
        }
        if ($fine->waived_at) {
            throw new \RuntimeException(__('a4.fine_is_waived'));
        }

        $fine->update([
            'waived_at' => now(),
            'waive_reason' => mb_substr($reason, 0, 255),
            'waive_reference_name' => $this->cleanReference($reference),
            'waived_by' => Auth::id(),
        ]);
    }

    /** Delete (void) a fine; a collected one takes its income out of the books with it (see StudentFine's model events). */
    public function void(StudentFine $fine, string $reason): void
    {
        DB::transaction(function () use ($fine, $reason) {
            $fine->forceFill(['void_reason' => mb_substr($reason, 0, 255)])->save();
            $fine->delete();
        });
    }

    /** Model-event hook: a collected fine was trashed — its income leaves the books. */
    public function onVoided(StudentFine $fine): void
    {
        if ($fine->is_collected) {
            AccountTransaction::allYears()
                ->where('source_module', 'student_fine')->where('source_id', $fine->id)->get()
                ->each->delete();
        }
    }

    /** Model-event hook: a collected fine came back from the trash — its income is re-applied. */
    public function onRestored(StudentFine $fine): void
    {
        if (! $fine->is_collected) {
            return;
        }

        $txns = AccountTransaction::allYears()->onlyTrashed()
            ->where('source_module', 'student_fine')->where('source_id', $fine->id)->get();

        if ($txns->isNotEmpty()) {
            $txns->each->restore();
        } else {
            $this->accounting->postFromSource(
                'student_fine', $fine->id, 'income', 'Student Fines', (float) $fine->amount,
                ($fine->collected_at ?? now())->toDateString(),
                'Student fine — '.$fine->reason.' ('.($fine->student?->full_name ?? '—').')',
            );
        }
    }
}
