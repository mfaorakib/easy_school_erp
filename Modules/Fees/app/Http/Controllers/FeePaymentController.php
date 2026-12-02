<?php

namespace Modules\Fees\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Fees\Models\FeePayment;
use Modules\Fees\Services\FeeService;
use Modules\Fees\Support\GuardedTrash;
use Modules\Fees\Support\PaymentListFilter;
use Modules\Fees\Support\ResolvesVoidReason;

/**
 * Receipts: every fee payment ever collected. A payment is a ledger row, so "Delete" is a
 * VOID — the fee is owed again and the income leaves the accounts, the row stays in the
 * Trash with its reason, and Restore re-applies it (refused if that would overpay the fee).
 * Payments are never edited; a mistake is voided or refunded.
 */
class FeePaymentController extends Controller implements HasMiddleware
{
    use GuardedTrash, ManagesTrash {
        GuardedTrash::restore insteadof ManagesTrash;
    }
    use ResolvesVoidReason;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:fees.view', only: ['index']),
            // Voiding a receipt takes the income back out of the books, so it has its own permission (not the fee-structure delete).
            new Middleware('permission:fees.void', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    public function __construct(private readonly FeeService $fees) {}

    protected function trashModel(): string
    {
        return FeePayment::class;
    }

    protected function trashName(Model $model): string
    {
        return (string) ($model->receipt_no ?: '#'.$model->getKey());
    }

    public function index(Request $request)
    {
        $payments = $this->scopeTrash(FeePayment::query(), $request)
            ->whereHas('assignment')   // the active session's fees (the assignment is year-scoped)
            ->with(['assignment.student', 'assignment.master.type', 'receiver'])
            ->tap(fn ($q) => PaymentListFilter::apply($q, $request))   // shared with "print everything that matches"
            ->orderByDesc('paid_on')->orderByDesc('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('fees::payments.index', [
            'payments' => $payments,
            'methods' => FeePayment::withTrashed()->select('method')->distinct()->orderBy('method')->pluck('method', 'method'),
        ]);
    }

    public function destroy(Request $request, FeePayment $payment)
    {
        try {
            $this->fees->voidPayment($payment, $this->voidReason($request));
        } catch (QueryException $e) {
            return back()->with('error', $e->getPrevious()?->getMessage() ?: __('a4.void_refunded'));
        }

        // Not back(): the receipt page the void form lives on no longer exists once the payment is voided.
        return redirect()->route('fees.payments.index')->with('status', __('a4.payment_voided', ['name' => $payment->receipt_no]));
    }

    protected function bulkDelete(Model $model): void
    {
        $this->fees->voidPayment($model, __('a4.voided_by', ['name' => request()->user()?->name ?? '—', 'date' => now()->format('d M Y')]));
    }
}
