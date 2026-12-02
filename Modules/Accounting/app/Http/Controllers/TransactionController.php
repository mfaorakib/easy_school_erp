<?php

namespace Modules\Accounting\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Concerns\ResolvesAcademicYear;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use App\Support\PrivateFile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Modules\Accounting\Models\AccountHead;
use Modules\Accounting\Models\AccountTransaction;
use Modules\Accounting\Models\BankAccount;
use Modules\Accounting\Services\AccountingService;

/**
 * Income / expense ledger.
 *
 * A transaction is a money row, so "Delete" does not just hide it: the bank
 * balance is derived from the live rows, which means trashing a row takes its
 * effect out of the balance and restoring puts it back — both are checked
 * against going overdrawn (AccountingService::assertNoOverdraft). There is no
 * bulk delete here: one row at a time keeps that check meaningful.
 */
class TransactionController extends Controller implements HasMiddleware
{
    use ManagesTrash;
    use ResolvesAcademicYear;

    public const METHODS = ['cash', 'bank', 'cheque', 'card', 'mobile'];

    public static function middleware(): array
    {
        return [
            new Middleware('permission:accounting.view', only: ['index', 'show', 'attachment']),
            new Middleware('permission:accounting.create', only: ['create', 'store']),
            new Middleware('permission:accounting.edit', only: ['edit', 'update']),
            new Middleware('permission:accounting.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    public function __construct(private readonly AccountingService $accounting) {}

    protected function trashModel(): string
    {
        return AccountTransaction::class;
    }

    public function index(Request $request)
    {
        $type = $this->type($request);
        $from = $request->input('from');
        $to = $request->input('to');

        // Defaults to every session, not the active one: this is the ledger,
        // and an accountant opening it expects the full history to be there.
        $filter = $this->academicYearFilter($request, defaultToActive: false);

        $query = $this->scopeTrash(AccountTransaction::type($type), $request)
            ->when($filter['yearId'], fn ($q) => $q->where('academic_year_id', $filter['yearId']))
            ->when($from, fn ($q) => $q->whereDate('transaction_date', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('transaction_date', '<=', $to))
            ->tap(fn ($q) => TableQuery::search($q, $request, ['title', 'reference', 'note', 'head.name', 'bankAccount.bank_name']));

        // Sum over the full filtered set BEFORE paginate() narrows the
        // query to one page — the badge must total every matching
        // transaction, not just the 20 shown.
        $total = (clone $query)->sum('amount');

        $transactions = $query->with(['head', 'bankAccount'])
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('accounting::transactions.index', $filter + compact('type', 'transactions', 'total', 'from', 'to'));
    }

    public function show(AccountTransaction $transaction)
    {
        $transaction->load(['head', 'bankAccount', 'creator', 'parent', 'adjustments']);

        return view('accounting::transactions.show', compact('transaction'));
    }

    public function create(Request $request)
    {
        $type = $this->type($request);

        return view('accounting::transactions.form', $this->formData(new AccountTransaction(['type' => $type]), $type));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        $this->accounting->record($data);

        return redirect()
            ->route('accounting.transactions.index', ['type' => $data['type']])
            ->with('status', __('a3.tx_recorded', ['type' => __('ui.'.$data['type'])]));
    }

    public function edit(AccountTransaction $transaction)
    {
        $this->refuseIfAutoPosted($transaction);

        return view('accounting::transactions.form', $this->formData($transaction, $transaction->type));
    }

    public function update(Request $request, AccountTransaction $transaction)
    {
        $this->refuseIfAutoPosted($transaction);

        $data = $this->validated($request, $transaction);

        if (! array_key_exists('attachment_path', $data)) {
            $data['attachment_path'] = $transaction->attachment_path;
        }

        $this->accounting->updateTransaction($transaction, $data);

        return redirect()
            ->route('accounting.transactions.index', ['type' => $data['type']])
            ->with('status', __('a3.tx_updated', ['type' => __('ui.'.$data['type'])]));
    }

    public function destroy(AccountTransaction $transaction): RedirectResponse
    {
        $this->refuseIfAutoPosted($transaction);

        $this->accounting->trashTransaction($transaction);

        return redirect()
            ->route('accounting.transactions.index', ['type' => $transaction->type])
            ->with('status', __('kit.trashed', ['name' => $transaction->title]));
    }

    /** Bringing a row back puts its money back into the balance, so it is checked like a new entry. */
    public function restore(Request $request, $id): RedirectResponse
    {
        $transaction = $this->trashQuery()->findOrFail($id);
        $this->refuseIfAutoPosted($transaction);

        if ($transaction->trashed()) {
            $this->accounting->restoreTransaction($transaction);
        }

        return back()->with('status', __('kit.restored', ['name' => $transaction->title]));
    }

    /**
     * The only way to open a voucher / receipt scan (QA item D-1): it sits on the private
     * disk, so /storage/accounting/... is not reachable. Same rule as the detail page.
     */
    public function attachment(AccountTransaction $transaction)
    {
        return PrivateFile::response($transaction->attachment_path, $transaction->attachmentName());
    }

    /** No bulk actions on the ledger. */
    public function bulk(Request $request): RedirectResponse
    {
        return back()->with('error', __('a3.no_bulk_ledger'));
    }

    /** Only a row that is already in the trash (its effect already off the balance) is ever deleted for good. */
    protected function beforeForceDelete(Model $model): void
    {
        $this->refuseIfAutoPosted($model);

        if ($model->attachment_path) {
            PrivateFile::delete($model->attachment_path);
        }
    }

    /** Auto-posted rows (fees, payroll, stock ...) and refund adjustments belong to the module that made them. */
    private function refuseIfAutoPosted(AccountTransaction $transaction): void
    {
        abort_if($transaction->isAutoPosted(), 403, __('a3.auto_posted_locked'));
    }

    private function type(Request $request): string
    {
        return in_array($request->input('type'), ['income', 'expense'], true)
            ? $request->input('type')
            : 'income';
    }

    private function formData(AccountTransaction $transaction, string $type): array
    {
        // So "Salaries", "Supplies" ... are in the expense list from the start (QA A-4).
        $this->accounting->ensureSystemHeads();

        // The row's own head/bank stay selectable even if they were deactivated since.
        $heads = AccountHead::where('type', $type)
            ->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $transaction->account_head_id))
            ->orderBy('name')->get();
        $banks = BankAccount::where(fn ($q) => $q->where('is_active', true)->orWhere('id', $transaction->bank_account_id))
            ->orderBy('bank_name')->get();

        return [
            'transaction' => $transaction,
            'type' => $type,
            'heads' => $heads->pluck('name', 'id'),
            'banks' => $banks->mapWithKeys(fn ($b) => [$b->id => $b->label()]),
            'methods' => collect(self::METHODS)->mapWithKeys(fn ($m) => [$m => $m === 'cash' ? __('ui.cash') : ucfirst($m)]),
        ];
    }

    private function validated(Request $request, ?AccountTransaction $existing = null): array
    {
        $type = $request->input('type');
        $type = in_array($type, ['income', 'expense'], true) ? $type : 'income';

        $request->validate([
            'type' => ['required', 'in:income,expense'],
            'account_head_id' => ['required', Rule::exists('account_heads', 'id')->where('type', $type)->whereNull('deleted_at')],
            'bank_account_id' => ['nullable', Rule::exists('bank_accounts', 'id')->whereNull('deleted_at')],
            'title' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:99999999.99', 'decimal:0,2'],
            // A record of something that already happened — a future date is a typo,
            // and so is a year nobody was alive for.
            'transaction_date' => ['required', 'date', 'after_or_equal:2000-01-01', 'before_or_equal:today'],
            'payment_method' => ['required', Rule::in(self::METHODS)],
            'reference' => ['nullable', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:1000'],
            'attachment' => ['nullable', 'file', 'max:4096', 'mimes:jpg,jpeg,png,gif,webp,pdf'],
        ], [
            'transaction_date.before_or_equal' => __('a3.date_not_future'),
            'transaction_date.after_or_equal' => __('a3.date_too_old'),
        ]);

        $data = $request->only('type', 'account_head_id', 'bank_account_id', 'title', 'amount', 'transaction_date', 'payment_method', 'reference', 'note');
        $data['bank_account_id'] = $request->bank_account_id ?: null;

        if ($request->hasFile('attachment')) {
            $data['attachment_path'] = PrivateFile::store($request->file('attachment'), 'accounting'); // private disk, streamed by accounting.transactions.attachment
        }

        return $data;
    }
}
