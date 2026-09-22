<?php

namespace Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Accounting\Http\Controllers\Concerns\ResolvesAcademicYear;
use Modules\Accounting\Models\BankAccount;
use Modules\Accounting\Services\AccountingService;

class BankAccountController extends Controller implements HasMiddleware
{
    use ResolvesAcademicYear;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:accounting.view', only: ['index']),
            new Middleware('permission:accounting.create', only: ['create', 'store']),
            new Middleware('permission:accounting.edit', only: ['edit', 'update']),
            new Middleware('permission:accounting.delete', only: ['destroy']),
        ];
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

        $accounts = BankAccount::orderBy('bank_name')->get();
        $balances = $accounts->mapWithKeys(fn ($a) => [$a->id => $accounting->bankBalance($a)]);

        $activity = $accounts->mapWithKeys(fn ($a) => [
            $a->id => $accounting->bankActivity($a, $filter['yearId']),
        ]);

        return view('accounting::banks.index', $filter + compact('accounts', 'balances', 'activity'));
    }

    public function create()
    {
        return view('accounting::banks.form', ['account' => new BankAccount]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['is_active'] = $request->boolean('is_active');

        BankAccount::create($data);

        return redirect()->route('accounting.banks.index')->with('status', 'Bank account saved.');
    }

    public function edit(BankAccount $bankAccount)
    {
        return view('accounting::banks.form', ['account' => $bankAccount]);
    }

    public function update(Request $request, BankAccount $bankAccount)
    {
        $data = $this->validated($request);
        $data['is_active'] = $request->boolean('is_active');

        $bankAccount->update($data);

        return redirect()->route('accounting.banks.index')->with('status', 'Bank account saved.');
    }

    public function destroy(BankAccount $bankAccount)
    {
        $inUse = $bankAccount->transactions()->exists()
            || \Modules\Accounting\Models\AccountTransfer::where('from_bank_account_id', $bankAccount->id)
                ->orWhere('to_bank_account_id', $bankAccount->id)
                ->exists();

        if ($inUse) {
            return back()->with('error', 'This bank account has transaction or transfer history — deactivate it instead of deleting.');
        }

        $bankAccount->delete();

        return redirect()->route('accounting.banks.index')->with('status', 'Bank account deleted.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'bank_name'       => ['required', 'string', 'max:255'],
            'account_name'    => ['nullable', 'string', 'max:255'],
            'account_number'  => ['nullable', 'string', 'max:255'],
            'account_type'    => ['nullable', 'string', 'max:255'],
            'opening_balance' => ['required', 'numeric', 'min:0'],
            'note'            => ['nullable', 'string'],
        ]);
    }
}
