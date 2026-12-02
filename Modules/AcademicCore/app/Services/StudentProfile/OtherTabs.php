<?php

namespace Modules\AcademicCore\Services\StudentProfile;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Models\StudentPromotion;
use Modules\Behaviour\Models\BehaviourRecord;
use Modules\Dormitory\Models\StudentDormitory;
use Modules\Documents\Models\CertificateTemplate;
use Modules\Documents\Models\DocumentGenerationLog;
use Modules\Documents\Models\DocumentIssuance;
use Modules\Documents\Models\IdCardTemplate;
use Modules\Leave\Models\LeaveType;
use Modules\Leave\Models\StudentLeaveApplication;
use Modules\Library\Models\BookIssue;
use Modules\Library\Models\LibraryMember;
use Modules\Transport\Models\StudentTransport;
use Modules\Wallet\Models\Wallet;
use Modules\Wallet\Models\WalletTransaction;

/**
 * The smaller tabs: behaviour, library, transport, dormitory, wallet, leave, documents, history.
 * Each reads its own module's tables and is only reached when that module is installed and the
 * viewer holds its view permission (see ProfileTabs).
 */
final class OtherTabs
{
    // -------------------------------------------------------------- KPI helpers

    /** The wallet balance of the student's login, or null when they have no wallet. */
    public static function walletBalance(Student $student): ?float
    {
        if (! $student->user_id) {
            return null;
        }

        $balance = Wallet::where('user_id', $student->user_id)->value('balance');

        return $balance === null ? null : (float) $balance;
    }

    /** Books the student has out right now. */
    public static function booksOut(Student $student): int
    {
        if (! $student->user_id) {
            return 0;
        }

        return BookIssue::where('is_returned', false)
            ->whereIn('library_member_id', LibraryMember::where('user_id', $student->user_id)->where('type', 'student')->select('id'))
            ->count();
    }

    // ---------------------------------------------------------------- behaviour

    public static function behaviour(ProfileContext $ctx, Request $request): array
    {
        $base = fn () => BehaviourRecord::allYears()
            ->where('student_id', $ctx->student->id)
            ->when($ctx->yearId, fn ($q) => $q->where('academic_year_id', $ctx->yearId));

        $summary = $base()->selectRaw('count(*) as n, coalesce(sum(points), 0) as points, coalesce(sum(points > 0), 0) as good, coalesce(sum(points < 0), 0) as bad')->first();

        $records = $base()
            ->with(['type', 'creator:id,name'])
            ->orderByDesc('incident_date')->orderByDesc('id')
            ->paginate(10, ['*'], 'beh_page')
            ->withQueryString();

        return ['summary' => $summary, 'records' => $records];
    }

    // ------------------------------------------------------------------ library

    public static function library(ProfileContext $ctx, Request $request): array
    {
        $memberIds = $ctx->student->user_id
            ? LibraryMember::where('user_id', $ctx->student->user_id)->where('type', 'student')->pluck('id')
            : collect();

        if ($memberIds->isEmpty()) {
            return ['member' => false];
        }

        $today = now()->toDateString();
        $summary = DB::table('book_issues')
            ->whereIn('library_member_id', $memberIds)->whereNull('deleted_at')
            ->selectRaw(
                'count(*) as issued, coalesce(sum(is_returned = 0), 0) as still_out, '
                .'coalesce(sum(is_returned = 0 and due_date < ?), 0) as overdue, '
                .'coalesce(sum(fine), 0) as fines, coalesce(sum(case when fine > 0 and fine_collected = 0 then fine else 0 end), 0) as fines_due',
                [$today],
            )->first();

        $out = BookIssue::whereIn('library_member_id', $memberIds)->where('is_returned', false)
            ->with('book')->orderBy('due_date')->limit(50)->get();

        $history = BookIssue::whereIn('library_member_id', $memberIds)->where('is_returned', true)
            ->with('book')->orderByDesc('issue_date')->orderByDesc('id')
            ->paginate(10, ['*'], 'lib_page')->withQueryString();

        return ['member' => true, 'summary' => $summary, 'out' => $out, 'history' => $history, 'today' => $today];
    }

    // ---------------------------------------------------------------- transport

    public static function transport(ProfileContext $ctx, Request $request): array
    {
        $rows = StudentTransport::allYears()
            ->where('student_id', $ctx->student->id)
            ->when($ctx->yearId, fn ($q) => $q->where('academic_year_id', $ctx->yearId))
            ->with(['route', 'vehicle'])
            ->orderByDesc('academic_year_id')->orderByDesc('id')
            ->paginate(10, ['*'], 'trp_page')->withQueryString();

        return ['rows' => $rows];
    }

    // --------------------------------------------------------------- dormitory

    public static function dormitory(ProfileContext $ctx, Request $request): array
    {
        $rows = StudentDormitory::allYears()
            ->where('student_id', $ctx->student->id)
            ->when($ctx->yearId, fn ($q) => $q->where('academic_year_id', $ctx->yearId))
            ->with(['room.dormitory', 'room.type'])
            ->orderByDesc('academic_year_id')->orderByDesc('id')
            ->paginate(10, ['*'], 'dorm_page')->withQueryString();

        return ['rows' => $rows];
    }

    // ------------------------------------------------------------------- wallet

    public static function wallet(ProfileContext $ctx, Request $request): array
    {
        $wallet = $ctx->student->user_id ? Wallet::where('user_id', $ctx->student->user_id)->first() : null;

        if (! $wallet) {
            return ['wallet' => null];
        }

        $transactions = WalletTransaction::where('wallet_id', $wallet->id)
            ->orderByDesc('transacted_on')->orderByDesc('id')
            ->paginate(10, ['*'], 'wal_page')->withQueryString();

        return ['wallet' => $wallet, 'transactions' => $transactions];
    }

    // -------------------------------------------------------------------- leave

    public static function leave(ProfileContext $ctx, Request $request): array
    {
        $base = fn () => StudentLeaveApplication::allYears()
            ->where('student_id', $ctx->student->id)
            ->when($ctx->yearId, fn ($q) => $q->where('academic_year_id', $ctx->yearId));

        $byStatus = $base()->selectRaw('status, count(*) as n, coalesce(sum(days), 0) as days')->groupBy('status')->get()->keyBy('status');

        $rows = $base()
            ->orderByDesc('from_date')->orderByDesc('id')
            ->paginate(10, ['*'], 'lv_page')->withQueryString();

        return [
            'byStatus' => $byStatus,
            'rows' => $rows,
            'typeNames' => Lookups::names(LeaveType::class, $rows->getCollection()->pluck('leave_type_id')),
        ];
    }

    // ---------------------------------------------------------------- documents

    public static function documents(ProfileContext $ctx, Request $request): array
    {
        $student = $ctx->student;

        // Uploaded files (the table below it in the view is the existing documents block).
        $documents = $student->documents()->with('type')->latest()->paginate(10, ['*'], 'doc_page')->withQueryString();

        $issued = null;
        if ($request->user()?->can('documents.generate') && TableGuard::has('document_generation_logs')) {
            $log = DocumentGenerationLog::query()
                ->where('holder_type', 'student')
                ->whereJsonContains('holder_ids', $student->id)
                ->with('generatedBy:id,name')
                ->orderByDesc('generated_at')->orderByDesc('id')
                ->paginate(10, ['*'], 'issued_page')->withQueryString();

            $cards = $log->getCollection()->where('document_type', DocumentGenerationLog::TYPE_ID_CARD)->pluck('template_id');
            $certs = $log->getCollection()->where('document_type', DocumentGenerationLog::TYPE_CERTIFICATE)->pluck('template_id');

            $numbers = TableGuard::has('document_issuances')
                ? DocumentIssuance::where('holder_type', 'student')->where('holder_id', $student->id)->orderByDesc('issued_at')->orderByDesc('id')->get()
                : collect();

            $issued = [
                'log' => $log,
                'cardNames' => Lookups::names(IdCardTemplate::class, $cards),
                'certNames' => Lookups::names(CertificateTemplate::class, $certs->merge($numbers->pluck('certificate_template_id'))),
                'numbers' => $numbers,
            ];
        }

        return ['documents' => $documents, 'issued' => $issued];
    }

    // ------------------------------------------------------------------ history

    public static function history(ProfileContext $ctx, Request $request): array
    {
        $startOf = fn ($yearId) => $ctx->years->get($yearId)?->start_date?->timestamp ?? 0;

        $records = $ctx->records
            ->sortByDesc(fn ($r) => [$startOf($r->academic_year_id), $r->id])
            ->values();

        $promotions = StudentPromotion::query()
            ->where('student_id', $ctx->student->id)
            ->orderByDesc('id')
            ->paginate(10, ['*'], 'promo_page')->withQueryString();

        $items = $promotions->getCollection();
        $classNames = Lookups::classes($items->pluck('previous_class_id')->merge($items->pluck('current_class_id')));
        $sectionNames = Lookups::sections($items->pluck('previous_section_id')->merge($items->pluck('current_section_id')));

        return ['records' => $records, 'promotions' => $promotions, 'promoClasses' => $classNames, 'promoSections' => $sectionNames];
    }
}
