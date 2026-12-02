<?php

namespace Modules\Accounting\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Concerns\ResolvesAcademicYear;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Accounting\Models\AccountTransfer;
use Modules\Accounting\Models\BankAccount;
use Modules\Accounting\Services\AccountingService;

/**
 * Transfers between two bank accounts. A transfer is a money row: it cannot be
 * edited into a different amount or different accounts (that is a delete + a new
 * transfer), only its purpose and date can be corrected. Trashing one moves the
 * money back, restoring it moves it again — both checked against overdrawing an
 * account. No bulk actions.
 */
class TransferController extends Controller implements HasMiddleware
{
    use ManagesTrash;
    use ResolvesAcademicYear;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:accounting.view', only: ['index', 'show']),
            new Middleware('permission:accounting.create', only: ['create', 'store']),
            new Middleware('permission:accounting.edit', only: ['edit', 'update']),
            new Middleware('permission:accounting.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    public function __construct(private readonly AccountingService $accounting) {}

    protected function trashModel(): string
    {
        return AccountTransfer::class;
    }

    protected function trashName(Model $model): string
    {
        return __('a3.transfer_name', ['id' => $model->getKey(), 'amount' => number_format((float) $model->amount, 2)]);
    }

    public function index(Request $request)
    {
        // Every session by default — like the ledger, this is a history.
        $filter = $this->academicYearFilter($request, defaultToActive: false);

        $transfers = $this->scopeTrash(AccountTransfer::with(['fromAccount', 'toAccount']), $request)
            ->when($filter['yearId'], fn ($q) => $q->where('academic_year_id', $filter['yearId']))
            ->tap(fn ($q) => TableQuery::search($q, $request, ['purpose', 'fromAccount.bank_name', 'toAccount.bank_name']))
            ->orderByDesc('transfer_date')
            ->orderByDesc('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('accounting::transfers.index', $filter + compact('transfers'));
    }

    public function show(AccountTransfer $transfer)
    {
        $transfer->load(['fromAccount', 'toAccount']);

        return view('accounting::transfers.show', compact('transfer'));
    }

    public function create()
    {
        return view('accounting::transfers.form', [
            'transfer' => new AccountTransfer,
            'accounts' => $this->accountOptions(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'from_bank_account_id' => ['required', 'exists:bank_accounts,id,deleted_at,NULL'],
            'to_bank_account_id' => ['required', 'exists:bank_accounts,id,deleted_at,NULL', 'different:from_bank_account_id'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:99999999.99', 'decimal:0,2'],
            'purpose' => ['nullable', 'string', 'max:255'],
            'transfer_date' => ['required', 'date', 'after_or_equal:2000-01-01', 'before_or_equal:today'],
        ], [
            'transfer_date.before_or_equal' => __('a3.date_not_future'),
            'transfer_date.after_or_equal' => __('a3.date_too_old'),
        ]);

        $this->accounting->transfer(
            (int) $data['from_bank_account_id'],
            (int) $data['to_bank_account_id'],
            (float) $data['amount'],
            $data['purpose'] ?? null,
            $data['transfer_date']
        );

        return redirect()->route('accounting.transfers.index')->with('status', __('a3.transfer_recorded'));
    }

    public function edit(AccountTransfer $transfer)
    {
        $transfer->load(['fromAccount', 'toAccount']);

        return view('accounting::transfers.form', [
            'transfer' => $transfer,
            'accounts' => $this->accountOptions(),
        ]);
    }

    public function update(Request $request, AccountTransfer $transfer)
    {
        $data = $request->validate([
            'purpose' => ['nullable', 'string', 'max:255'],
            'transfer_date' => ['required', 'date', 'after_or_equal:2000-01-01', 'before_or_equal:today'],
        ], [
            'transfer_date.before_or_equal' => __('a3.date_not_future'),
            'transfer_date.after_or_equal' => __('a3.date_too_old'),
        ]);

        $transfer->update($data);

        return redirect()->route('accounting.transfers.index')->with('status', __('a3.transfer_updated'));
    }

    public function destroy(AccountTransfer $transfer): RedirectResponse
    {
        $this->accounting->trashTransfer($transfer);

        return redirect()->route('accounting.transfers.index')->with('status', __('kit.trashed', ['name' => $this->trashName($transfer)]));
    }

    public function restore(Request $request, $id): RedirectResponse
    {
        $transfer = $this->trashQuery()->findOrFail($id);

        if ($transfer->trashed()) {
            $this->accounting->restoreTransfer($transfer);
        }

        return back()->with('status', __('kit.restored', ['name' => $this->trashName($transfer)]));
    }

    /** No bulk actions on the ledger. */
    public function bulk(Request $request): RedirectResponse
    {
        return back()->with('error', __('a3.no_bulk_ledger'));
    }

    private function accountOptions()
    {
        return BankAccount::active()->orderBy('bank_name')->get()->mapWithKeys(fn ($a) => [$a->id => $a->label()]);
    }
}
