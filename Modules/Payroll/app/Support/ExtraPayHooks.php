<?php

namespace Modules\Payroll\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Modules\Payroll\Models\Payslip;
use Modules\Payroll\Services\ExtraPayService;

/**
 * Wires extra-duty pay to the things that earn it, without those modules knowing Payroll exists:
 *
 *   exam duty marked attended      -> a pending extra payment (Examination)
 *   proxy class marked taken       -> a pending extra payment (Timetable)
 *   notebook check recorded        -> a pending extra payment (Homework)
 *   any of them cancelled/deleted  -> that pending payment is cancelled (a PAID one is flagged, never undone)
 *   payslip deleted / restored     -> its extra-duty lines come off / go back on
 *
 * Every hook is guarded: the source model class must exist and its table must exist (the Timetable and Homework
 * models may not be installed yet), and a failure here is reported but never stops the source record from saving.
 */
class ExtraPayHooks
{
    public const EXAM_DUTY = 'Modules\\Examination\\Models\\ExamDuty';

    public const PROXY_CLASS = 'Modules\\Timetable\\Models\\ProxyClass';

    public const NOTEBOOK_CHECK = 'Modules\\Homework\\Models\\NotebookCheck';

    /** @var array<string, bool> sources whose table has been seen to exist (a "no" is not remembered: it may be migrated later) */
    private static array $ready = [];

    public static function register(): void
    {
        // An exam duty earns when it is attended.
        self::listen(self::EXAM_DUTY, function (string $class) {
            $class::saved(fn (Model $m) => self::run($class, fn (ExtraPayService $s) => $m->status === 'attended'
                ? $s->fromExamDuty($m, revive: $m->wasChanged('status'))
                : ($m->wasChanged('status') ? $s->cancelForSource($m, __('p8.reason_duty_not_attended')) : null)));
            $class::deleted(fn (Model $m) => self::run($class, fn (ExtraPayService $s) => $s->cancelForSource($m, __('p8.reason_source_deleted'))));
            $class::restored(fn (Model $m) => self::run($class, fn (ExtraPayService $s) => $m->status === 'attended' ? $s->fromExamDuty($m) : null));
        });

        // A proxy class earns when it was taken (by the substitute teacher).
        self::listen(self::PROXY_CLASS, function (string $class) {
            $class::saved(fn (Model $m) => self::run($class, fn (ExtraPayService $s) => $m->status === 'taken'
                ? $s->fromProxyClass($m, revive: $m->wasChanged('status'))
                : ($m->wasChanged('status') ? $s->cancelForSource($m, __('p8.reason_proxy_not_taken')) : null)));
            $class::deleted(fn (Model $m) => self::run($class, fn (ExtraPayService $s) => $s->cancelForSource($m, __('p8.reason_source_deleted'))));
            $class::restored(fn (Model $m) => self::run($class, fn (ExtraPayService $s) => $m->status === 'taken' ? $s->fromProxyClass($m) : null));
        });

        // A notebook check earns the moment it is recorded; correcting its count while the pay is still pending corrects the pay.
        self::listen(self::NOTEBOOK_CHECK, function (string $class) {
            $class::saved(fn (Model $m) => self::run($class, fn (ExtraPayService $s) => $s->fromNotebookCheck($m, revive: false)));
            $class::deleted(fn (Model $m) => self::run($class, fn (ExtraPayService $s) => $s->cancelForSource($m, __('p8.reason_source_deleted'))));
            $class::restored(fn (Model $m) => self::run($class, fn (ExtraPayService $s) => $s->fromNotebookCheck($m)));
        });

        // A deleted payslip gives its extra-duty pay back; a restored one takes what is pending for its month.
        // `deleting`, not `deleted`: a payslip removed for good takes its rows with it (the FK would blank their link first).
        Payslip::deleting(fn (Payslip $p) => self::run(Payslip::class, fn (ExtraPayService $s) => $p->isPaid() ? null : $s->releaseFromPayslip($p)));
        Payslip::restored(fn (Payslip $p) => self::run(Payslip::class, fn (ExtraPayService $s) => $s->reattachToPayslip($p)));
    }

    /** Register only when the source model exists at all (it may land after Payroll). @param callable(class-string): void $register */
    private static function listen(string $class, callable $register): void
    {
        if (class_exists($class)) {
            $register($class);
        }
    }

    /** @param callable(ExtraPayService): mixed $do */
    private static function run(string $sourceClass, callable $do): void
    {
        try {
            if (! self::ready($sourceClass)) {
                return;
            }

            $do(app(ExtraPayService::class));
        } catch (\Throwable $e) {
            // Awarding or withdrawing an honorarium must never stop the duty / class / check from being saved.
            report($e);
        }
    }

    private static function ready(string $sourceClass): bool
    {
        if (self::$ready[$sourceClass] ?? false) {
            return true;
        }

        $table = (new $sourceClass)->getTable();
        if (! Schema::hasTable($table) || ! Schema::hasTable('staff_extra_payments')) {
            return false;
        }

        return self::$ready[$sourceClass] = true;
    }
}
