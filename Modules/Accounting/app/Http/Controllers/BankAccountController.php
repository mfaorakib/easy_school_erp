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
use Modules\Accounting\Http\Controllers\Concerns\GuardsBulkDelete;
use Modules\Accounting\Models\AccountTransfer;
use Modules\Accounting\Models\BankAccount;
use Modules\Accounting\Services\AccountingService;

class BankAccountController extends Controller implements HasMiddleware
{
    use GuardsBulkDelete;
    use ManagesTrash { bulk as protected trashBulk; }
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

    protected function trashModel(): string
    {
        return BankAccount::class;
    }

    /**
     * Bank accounts, with each one's session activity alongside its balance.
     *
     * The balance itself is NEVER filtered by session. What is in the account
     * is what is in it — there is no such thing as "the 2027 balance" of a
     * real bank account, and slicing it by year is exactly what once made the
     * same account read 120,500 in one session and 500,000 in the next (the
     * lifetime opening balance plus only one year's movements). The session
     * picker therefore adds columns — money in and out of this account during
     * that session — and leaves the balance alone.
     */
    public function index(Request $request, AccountingService $accounting)
    {
        $filter = $this->academicYearFilter($request, defaultToActive: false);

        $accounts = $this->scopeTrash(BankAccount::query(), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['bank_name', 'account_name', 'account_number', 'account_type']))
            ->orderBy('bank_name')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        $balances = $accounts->getCollection()->mapWithKeys(fn ($a) => [$a->id => $accounting->bankBalance($a)]);
        $activity = $accounts->getCollection()->mapWithKeys(fn ($a) => [
            $a->id => $accounting->bankActivity($a, $filter['yearId']),
        ]);

        return view('accounting::banks.index', $filter + compact('accounts', 'balances', 'activity'));
    }

    public function show(BankAccount $bankAccount, AccountingService $accounting)
    {
        $balance = $accounting->bankBalance($bankAccount);
        $activity = $accounting->bankActivity($bankAccount);
        $recent = $bankAccount->transactions()->with('head')->orderByDesc('transaction_date')->orderByDesc('id')->limit(10)->get();

        return view('accounting::banks.show', ['account' => $bankAccount] + compact('balance', 'activity', 'recent'));
    }

    public function create()
    {
        return view('accounting::banks.form', ['account' => new BankAccount]);
    }

    public function store(Request $request)
    {
        BankAccount::create($this->validated($request));

        return redirect()->route('accounting.banks.index')->with('status', __('a3.bank_saved'));
    }

    public function edit(BankAccount $bankAccount)
    {
        return view('accounting::banks.form', ['account' => $bankAccount]);
    }

    public function update(Request $request, BankAccount $bankAccount)
    {
        $bankAccount->update($this->validated($request));

        return redirect()->route('accounting.banks.index')->with('status', __('a3.bank_saved'));
    }

    public function destroy(BankAccount $bankAccount): RedirectResponse
    {
        if ($reason = $this->deleteBlocker($bankAccount)) {
            return back()->with('error', $reason);
        }

        $bankAccount->delete();

        return redirect()->route('accounting.banks.index')->with('status', __('kit.trashed', ['name' => $bankAccount->label()]));
    }

    public function bulk(Request $request): RedirectResponse
    {
        return $this->guardedBulk($request, fn () => $this->trashBulk($request));
    }

    /** Once an account has moved money — even money since put in the trash — it is kept; deactivate it instead. */
    protected function deleteBlocker(Model $model): ?string
    {
        $inUse = $model->transactions()->withTrashed()->exists()
            || AccountTransfer::withTrashed()
                ->where(fn ($q) => $q->where('from_bank_account_id', $model->id)->orWhere('to_bank_account_id', $model->id))
                ->exists();

        return $inUse ? __('a3.bank_in_use') : null;
    }

    protected function trashName(Model $model): string
    {
        return $model->label();
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'bank_name' => ['required', 'string', 'max:255'],
            'account_name' => ['nullable', 'string', 'max:255'],
            'account_number' => ['nullable', 'string', 'max:255'],
            'account_type' => ['nullable', 'string', 'max:255'],
            'opening_balance' => ['required', 'numeric', 'min:0', 'max:99999999.99', 'decimal:0,2'],
            'note' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}
