<?php

namespace Modules\Fees\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\BanglaPdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Fees\Models\FeePayment;
use Modules\Fees\Models\FeeReceiptTemplate;
use Modules\Fees\Support\PaymentListFilter;

/**
 * Print MANY fee receipts at once — one per page, or two per A4 page — as a print page or a PDF.
 *
 * Three ways to say which receipts:
 *   ids      the rows ticked on the Receipts list (POST — a tick list does not fit a URL)
 *   filtered everything the list's current filters match (GET: ?q, method, from, to)
 *   student  every receipt of one student (GET: ?student_id), from the fee collection page
 *
 * Each receipt is rendered by the SAME partial as the single receipt page, so a change to the
 * school's receipt design shows up in both. Voided (deleted) receipts are never printed; they
 * are counted and the user is told how many were left out. At most CAP receipts per print.
 */
class FeeReceiptPrintController extends Controller implements HasMiddleware
{
    public const CAP = 300;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:fees.view'),
        ];
    }

    public function __invoke(Request $request)
    {
        $data = $request->validate([
            'scope' => ['nullable', 'in:ids,filtered,student'],
            'ids' => ['nullable', 'array', 'max:'.self::CAP],
            'ids.*' => ['integer'],
            'student_id' => ['nullable', 'integer'],
            'layout' => ['nullable', 'in:1,2'],
            'format' => ['nullable', 'in:html,pdf'],
            'q' => ['nullable', 'string', 'max:100'],
            'method' => ['nullable', 'string', 'max:50'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        // The filter helpers read the query string (as the list does); a filter posted in the body counts too.
        $request->query->add($request->only(PaymentListFilter::KEYS));

        $scope = $data['scope'] ?? (array_key_exists('ids', $data) ? 'ids' : 'filtered');
        $layout = ($data['layout'] ?? '1') === '2' ? '2' : '1';

        [$constrain, $form, $backUrl, $requested] = $this->scope($request, $scope, $data);

        $total = $constrain($this->live())->count();
        $payments = $constrain($this->live())
            ->with(['assignment.student', 'assignment.master.type', 'receiver'])
            ->orderByDesc('paid_on')->orderByDesc('id')
            ->limit(self::CAP)
            ->get();
        $voided = $constrain(FeePayment::onlyTrashed()->whereHas('assignment'))->count();
        // Ticked rows that are neither printed nor voided (no longer there, or their fee was unassigned).
        $missing = $requested === null ? 0 : max(0, $requested - $payments->count() - $voided);

        $notes = [['text' => __('p3.receipts_count', ['n' => number_format($payments->count())])]];
        if ($voided > 0) {
            $notes[] = ['text' => __('p3.voided_skipped', ['n' => number_format($voided)]), 'warn' => true];
        }
        if ($missing > 0) {
            $notes[] = ['text' => __('p3.unavailable_skipped', ['n' => number_format($missing)]), 'warn' => true];
        }
        if ($total > self::CAP) {
            $notes[] = ['text' => __('p3.capped_note', ['cap' => self::CAP, 'total' => number_format($total)]), 'warn' => true];
        }

        $view = view('fees::payments.print', [
            'payments' => $payments,
            'template' => FeeReceiptTemplate::current(),
            'layout' => $layout,
            'title' => __('p3.receipts_title'),
            'backUrl' => $backUrl,
            'form' => $form,
            'notes' => $notes,
            'pdf' => false,
        ]);

        if (($data['format'] ?? null) === 'pdf') {
            // 300 pages of mPDF is heavy: give this one web request room (a CLI run — tests, queue — is already unlimited
            // and must stay so: set_time_limit() there would cap the whole process).
            if (! app()->runningInConsole()) {
                @set_time_limit(300);
                @ini_set('memory_limit', '768M');
            }

            return response(BanglaPdf::raw($view->with('pdf', true)->render()), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="fee-receipts-'.now()->format('Ymd-His').'.pdf"',
            ]);
        }

        return $view;
    }

    /** Receipts that still count: not voided, and belonging to a fee of the active session (as on the list). */
    private function live(): Builder
    {
        return FeePayment::query()->whereHas('assignment');
    }

    /**
     * What the chosen scope means, as [how to narrow a payments query, the form that re-submits this
     * same selection (layout toggle / Download PDF), where Back goes, how many rows were ticked (ids only)].
     *
     * @return array{0: \Closure, 1: array{method: string, action: string, fields: array}, 2: string, 3: ?int}
     */
    private function scope(Request $request, string $scope, array $data): array
    {
        $action = route('fees.payments.receipts.print');

        if ($scope === 'ids') {
            $ids = array_values(array_unique(array_map('intval', $data['ids'] ?? [])));

            return [
                fn (Builder $q) => $q->whereKey($ids),
                ['method' => 'POST', 'action' => $action, 'fields' => array_merge([['scope', 'ids']], array_map(fn ($id) => ['ids[]', $id], $ids))],
                route('fees.payments.index'),
                count($ids),
            ];
        }

        if ($scope === 'student') {
            $studentId = (int) ($data['student_id'] ?? 0);

            return [
                fn (Builder $q) => $q->whereHas('assignment', fn ($a) => $a->where('student_id', $studentId)),
                ['method' => 'GET', 'action' => $action, 'fields' => [['scope', 'student'], ['student_id', $studentId]]],
                route('fees.collect.index', ['student_id' => $studentId]),
                null,
            ];
        }

        $fields = [['scope', 'filtered']];
        foreach (PaymentListFilter::KEYS as $key) {
            if ($request->filled($key)) {
                $fields[] = [$key, (string) $request->query($key)];
            }
        }

        return [
            fn (Builder $q) => PaymentListFilter::apply($q, $request),
            ['method' => 'GET', 'action' => $action, 'fields' => $fields],
            route('fees.payments.index', $request->only(PaymentListFilter::KEYS)),
            null,
        ];
    }
}
