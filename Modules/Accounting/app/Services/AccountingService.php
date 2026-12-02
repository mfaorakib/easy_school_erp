<?php

namespace Modules\Accounting\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Models\AccountHead;
use Modules\Accounting\Models\AccountTransaction;
use Modules\Accounting\Models\AccountTransfer;
use Modules\Accounting\Models\BankAccount;

/**
 * Accounting engine.
 *
 * Balances are always DERIVED, never stored:
 *   bank balance = opening_balance
 *                + Σ income posted to it   + Σ transfers into it
 *                − Σ expense paid from it  − Σ transfers out of it
 * A transaction with no bank account is cash and touches no bank balance.
 *
 * Because the balance is derived from the live rows, moving a transaction or a
 * transfer to the trash takes its effect out of the balance and restoring it puts
 * it back — which is why those two actions go through here and are checked by
 * assertNoOverdraft() like any other money movement.
 */
class AccountingService
{
    /**
     * The heads the rest of the system posts to (fees, payroll, advances, stock,
     * refunds ...). They are created the first time something posts to them, but
     * an accountant opening the expense form before that would not find "Salaries"
     * or "Supplies" in the list (QA A-4) — so the forms call ensureSystemHeads().
     *
     * @var list<array{0:string,1:string}>
     */
    public const SYSTEM_HEADS = [
        ['Tuition Fees', AccountHead::TYPE_INCOME],
        ['Inventory Sales', AccountHead::TYPE_INCOME],
        ['Library Fines', AccountHead::TYPE_INCOME],
        ['Student Fines', AccountHead::TYPE_INCOME],
        ['Refunds & Returns (money in)', AccountHead::TYPE_INCOME],
        ['Salaries', AccountHead::TYPE_EXPENSE],
        ['Salary Advance', AccountHead::TYPE_EXPENSE],
        ['Supplies', AccountHead::TYPE_EXPENSE],
        ['Stipends & Scholarships', AccountHead::TYPE_EXPENSE],
        ['Refunds & Returns (money out)', AccountHead::TYPE_EXPENSE],
    ];

    /** Make sure the system heads exist (lazily, no seeder). A head the school trashed on purpose is left alone. */
    public function ensureSystemHeads(): void
    {
        $have = AccountHead::withTrashed()->get(['name', 'type'])
            ->mapWithKeys(fn ($h) => [$h->type.'|'.$h->name => true]);

        foreach (self::SYSTEM_HEADS as [$name, $type]) {
            if (! $have->has($type.'|'.$name)) {
                AccountHead::create(['name' => $name, 'type' => $type, 'is_active' => true]);
            }
        }
    }

    /** The named head, created on first use; a head that was trashed is brought back rather than duplicated. */
    private function head(string $name, string $type): AccountHead
    {
        $head = AccountHead::withTrashed()->where('name', $name)->where('type', $type)->orderBy('deleted_at')->first();

        if (! $head) {
            return AccountHead::create(['name' => $name, 'type' => $type, 'is_active' => true]);
        }
        if ($head->trashed()) {
            $head->restore();
        }

        return $head;
    }

    /** How much a transaction moves its bank account's balance: income adds, expense takes away. */
    public function effectOf(AccountTransaction $transaction): float
    {
        $amount = (float) $transaction->amount;

        return $transaction->type === AccountTransaction::TYPE_INCOME ? $amount : -$amount;
    }

    /**
     * The one bank-balance rule (QA A-1): an operation that takes money out of a
     * bank account — an expense, a payroll payment by bank, a transfer, or bringing
     * an old expense back from the trash — is refused when it would leave the
     * account below zero. Every path that moves bank money calls this, so there is
     * a single place to change the rule.
     *
     * `$delta` is the net change the operation makes to the account (negative =
     * money out). An operation that only adds money is never refused. Call it
     * inside a DB transaction so the row lock holds until commit.
     *
     * @throws ValidationException
     */
    public function assertNoOverdraft(?int $bankAccountId, float $delta, string $field = 'amount'): void
    {
        if (! $bankAccountId || $delta >= 0) {
            return;
        }

        $bank = BankAccount::lockForUpdate()->find($bankAccountId);
        if (! $bank) {
            return;
        }

        $balance = $this->bankBalance($bank);

        if (round($balance + $delta, 2) < 0) {
            throw ValidationException::withMessages([
                $field => __('a3.insufficient_funds', [
                    'bank' => $bank->bank_name,
                    'available' => number_format(max(0.0, $balance), 2),
                ]),
            ]);
        }
    }

    /** Record an income or expense entry. */
    public function record(array $data): AccountTransaction
    {
        return DB::transaction(function () use ($data) {
            if (($data['type'] ?? null) === AccountTransaction::TYPE_EXPENSE) {
                $this->assertNoOverdraft($data['bank_account_id'] ?? null, -(float) $data['amount']);
            }

            return AccountTransaction::create([
                'type' => $data['type'],
                'account_head_id' => $data['account_head_id'],
                'bank_account_id' => $data['bank_account_id'] ?? null,
                'title' => $data['title'],
                'amount' => $data['amount'],
                'transaction_date' => $data['transaction_date'] ?? now()->toDateString(),
                'payment_method' => $data['payment_method'] ?? 'cash',
                'reference' => $data['reference'] ?? null,
                'note' => $data['note'] ?? null,
                'attachment_path' => $data['attachment_path'] ?? null,
                'created_by' => Auth::id(),
            ]);
        });
    }

    /**
     * Edit a hand-entered transaction. The bank balance is derived, so the new
     * figures take effect at once — an edit that would overdraw a bank account (a
     * bigger expense, an income moved to another account ...) is refused exactly
     * like a new entry would be.
     */
    public function updateTransaction(AccountTransaction $transaction, array $data): AccountTransaction
    {
        return DB::transaction(function () use ($transaction, $data) {
            $net = [];
            if ($transaction->bank_account_id) {
                $net[$transaction->bank_account_id] = -$this->effectOf($transaction);
            }

            if (! empty($data['bank_account_id'])) {
                $bankId = (int) $data['bank_account_id'];
                $net[$bankId] = ($net[$bankId] ?? 0.0)
                    + $this->effectOf(new AccountTransaction(['type' => $data['type'], 'amount' => $data['amount']]));
            }

            foreach ($net as $bankId => $delta) {
                $this->assertNoOverdraft((int) $bankId, $delta);
            }

            $transaction->update($data);

            return $transaction;
        });
    }

    /** Move a hand-entered transaction to the trash — its effect leaves the bank balance with it, which must not overdraw the account. */
    public function trashTransaction(AccountTransaction $transaction): void
    {
        DB::transaction(function () use ($transaction) {
            $this->assertNoOverdraft($transaction->bank_account_id, -$this->effectOf($transaction));
            $transaction->delete();
        });
    }

    /** Bring a trashed transaction back — and with it its effect on the bank balance. */
    public function restoreTransaction(AccountTransaction $transaction): void
    {
        DB::transaction(function () use ($transaction) {
            $this->assertNoOverdraft($transaction->bank_account_id, $this->effectOf($transaction));
            $transaction->restore();
        });
    }

    /**
     * Post an income/expense entry on behalf of ANOTHER module (Fees,
     * Payroll, Inventory) whenever real money actually moves there —
     * idempotent: if this exact (sourceModule, sourceId) pair was already
     * posted, does nothing and returns null, so a source action that runs
     * twice (or a retried request) can never double-count. Posts as cash
     * unless the caller passes $bankAccountId (Payroll's bank-paid payslips
     * do) — most source modules still don't capture which bank a payment
     * landed in, so cash stays the default rather than a hard requirement.
     *
     * An expense paid from a bank account is refused if the account cannot cover
     * it (A-1). A date in the future is posted as today (A-3): the money moves
     * when the source module records it, and a 2030 expense sitting in this year's
     * books helps nobody.
     *
     * The named head is auto-created once and then reused for good. Heads are
     * a permanent chart of accounts, not a per-session catalog, so "Tuition
     * Fees" keeps meaning the same line across every year — which is what
     * makes a year-on-year comparison possible at all.
     */
    public function postFromSource(
        string $sourceModule,
        int $sourceId,
        string $type,
        string $headName,
        float $amount,
        string $date,
        ?string $title = null,
        ?int $bankAccountId = null,
    ): ?AccountTransaction {
        if ($amount <= 0) {
            return null;
        }

        // Look across ALL years and include soft-deleted rows: the (source_module,
        // source_id) uniqueness is global (the DB unique index isn't year- or
        // trash-scoped), so a year-scoped/non-trashed exists() could miss an
        // existing row and then 500 on the unique index instead of no-op'ing.
        $alreadyPosted = AccountTransaction::withTrashed()->allYears()
            ->where('source_module', $sourceModule)
            ->where('source_id', $sourceId)
            ->exists();

        if ($alreadyPosted) {
            return null;
        }

        [$when, $note] = $this->postingDate($date);

        return DB::transaction(function () use ($sourceModule, $sourceId, $type, $headName, $amount, $title, $bankAccountId, $when, $note) {
            if ($type === AccountTransaction::TYPE_EXPENSE) {
                $this->assertNoOverdraft($bankAccountId, -$amount, 'bank_account_id');
            }

            return AccountTransaction::create([
                'type' => $type,
                'account_head_id' => $this->head($headName, $type)->id,
                'bank_account_id' => $bankAccountId,
                'title' => $title ?? $headName,
                'amount' => $amount,
                'transaction_date' => $when,
                'payment_method' => $bankAccountId ? 'bank' : 'cash',
                'note' => $note,
                'source_module' => $sourceModule,
                'source_id' => $sourceId,
                'created_by' => Auth::id(),
            ]);
        });
    }

    /**
     * The date an auto-posted entry is booked on, plus a note when it had to be
     * changed. Today or earlier is kept as given; a date still to come is booked today.
     *
     * @return array{0:string, 1:?string}
     */
    private function postingDate(string $date): array
    {
        $given = Carbon::parse($date)->startOfDay();

        if ($given->gt(Carbon::today())) {
            return [
                Carbon::today()->toDateString(),
                __('a3.future_date_note', ['date' => $given->toDateString()]),
            ];
        }

        return [$given->toDateString(), null];
    }

    /**
     * Take back what a source module posted — the source record itself was
     * deleted, so its expense (or income) must leave the books with it. The row
     * goes to the trash, not away, and reinstateFromSource() puts it back.
     */
    public function voidFromSource(string $sourceModule, int $sourceId): void
    {
        $transaction = AccountTransaction::allYears()
            ->where('source_module', $sourceModule)
            ->where('source_id', $sourceId)
            ->first();

        if ($transaction) {
            DB::transaction(function () use ($transaction) {
                $this->assertNoOverdraft($transaction->bank_account_id, -$this->effectOf($transaction), 'bank_account_id');
                $transaction->delete();
            });
        }
    }

    /** The reverse of voidFromSource(). */
    public function reinstateFromSource(string $sourceModule, int $sourceId): void
    {
        $transaction = AccountTransaction::allYears()->onlyTrashed()
            ->where('source_module', $sourceModule)
            ->where('source_id', $sourceId)
            ->first();

        if ($transaction) {
            DB::transaction(function () use ($transaction) {
                $this->assertNoOverdraft($transaction->bank_account_id, $this->effectOf($transaction), 'bank_account_id');
                $transaction->restore();
            });
        }
    }

    /**
     * The original auto-posted transaction for a source record, if one exists.
     * Searches across ALL academic years: a refund/return can be processed in
     * a later year than the original was posted in (the source record — a
     * FeePayment, ItemSell, ... — is not year-scoped and route-binds fine), so
     * a year-scoped lookup would return null and the correction would silently
     * never post, leaving the ledger permanently overstated.
     */
    public function transactionFor(string $sourceModule, int $sourceId): ?AccountTransaction
    {
        return AccountTransaction::allYears()
            ->where('source_module', $sourceModule)
            ->where('source_id', $sourceId)
            ->first();
    }

    /**
     * Post a correction against an already-posted transaction (a partial
     * product return, a fee refund, ...) — the original is NEVER edited or
     * deleted, so the ledger always shows exactly what really happened and
     * when. A reduction in income is posted as an EXPENSE (and a reduction in
     * expense as INCOME) under a dedicated "Refunds & Returns" head, so
     * summary()/bankBalance() keep summing by type unchanged — an adjustment
     * is just another real transaction, linked back via parent_transaction_id
     * for traceability. Deliberately does NOT reuse postFromSource()'s
     * (source_module, source_id) idempotency key, since more than one
     * adjustment can legitimately be posted against the same original entry
     * (e.g. two separate partial returns) — parent_transaction_id is the only
     * link, and it carries no uniqueness constraint.
     */
    public function postAdjustment(
        AccountTransaction $original,
        float $amount,
        string $reason,
        ?string $date = null,
        ?int $bankAccountId = null,
    ): ?AccountTransaction {
        if ($amount <= 0) {
            return null;
        }

        $reversedType = $original->type === AccountTransaction::TYPE_INCOME
            ? AccountTransaction::TYPE_EXPENSE
            : AccountTransaction::TYPE_INCOME;

        $headName = $original->type === AccountTransaction::TYPE_INCOME
            ? 'Refunds & Returns (money out)'
            : 'Refunds & Returns (money in)';

        [$when] = $this->postingDate($date ?? now()->toDateString());

        return DB::transaction(function () use ($original, $amount, $reason, $bankAccountId, $reversedType, $headName, $when) {
            if ($reversedType === AccountTransaction::TYPE_EXPENSE) {
                $this->assertNoOverdraft($bankAccountId, -$amount, 'bank_account_id');
            }

            return AccountTransaction::create([
                'type' => $reversedType,
                'account_head_id' => $this->head($headName, $reversedType)->id,
                'bank_account_id' => $bankAccountId,
                'title' => 'Adjustment — '.$reason,
                'amount' => $amount,
                'transaction_date' => $when,
                'payment_method' => $bankAccountId ? 'bank' : 'cash',
                'is_adjustment' => true,
                'adjustment_reason' => $reason,
                'parent_transaction_id' => $original->id,
                'created_by' => Auth::id(),
            ]);
        });
    }

    /** Move money between two distinct bank accounts. */
    public function transfer(int $fromId, int $toId, float $amount, ?string $purpose = null, ?string $date = null): AccountTransfer
    {
        if ($fromId === $toId) {
            throw ValidationException::withMessages(['to_bank_account_id' => __('a3.two_different_accounts')]);
        }
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => __('a3.amount_positive')]);
        }

        // Funds check inside a locked transaction: without it a transfer could
        // exceed the source account's balance and drive it negative, and two
        // concurrent transfers could both read the same pre-transfer balance.
        return DB::transaction(function () use ($fromId, $toId, $amount, $purpose, $date) {
            $this->assertNoOverdraft($fromId, -$amount);

            return AccountTransfer::create([
                'from_bank_account_id' => $fromId,
                'to_bank_account_id' => $toId,
                'amount' => $amount,
                'purpose' => $purpose,
                'transfer_date' => $date ?? now()->toDateString(),
                'created_by' => Auth::id(),
            ]);
        });
    }

    /**
     * Move a transfer to the trash. The money goes back to the source account and
     * leaves the destination — so the destination must still be able to cover it.
     */
    public function trashTransfer(AccountTransfer $transfer): void
    {
        DB::transaction(function () use ($transfer) {
            $this->assertNoOverdraft($transfer->to_bank_account_id, -(float) $transfer->amount);
            $transfer->delete();
        });
    }

    /** Bring a trashed transfer back: the source account must again be able to cover it. */
    public function restoreTransfer(AccountTransfer $transfer): void
    {
        DB::transaction(function () use ($transfer) {
            $this->assertNoOverdraft($transfer->from_bank_account_id, -(float) $transfer->amount);
            $transfer->restore();
        });
    }

    /**
     * What moved through an account during one session (or over all time when
     * $academicYearId is null).
     *
     * This is the answer to "how much did we take in and pay out of this
     * account this session", which is a real question — unlike "this session's
     * balance", which is not one: the balance is a running total of everything
     * that ever happened, so it cannot be sliced by year without inventing
     * money. bankBalance() therefore stays unfiltered and this sits beside it.
     *
     * @return array{in:float, out:float, net:float}
     */
    public function bankActivity(BankAccount $account, ?int $academicYearId = null): array
    {
        $scoped = fn ($q) => $q->when($academicYearId, fn ($w) => $w->where('academic_year_id', $academicYearId));

        $income = (float) $scoped($account->transactions()->type(AccountTransaction::TYPE_INCOME))->sum('amount');
        $expense = (float) $scoped($account->transactions()->type(AccountTransaction::TYPE_EXPENSE))->sum('amount');
        $transfIn = (float) $scoped(AccountTransfer::where('to_bank_account_id', $account->id))->sum('amount');
        $transfOut = (float) $scoped(AccountTransfer::where('from_bank_account_id', $account->id))->sum('amount');

        $in = $income + $transfIn;
        $out = $expense + $transfOut;

        return ['in' => round($in, 2), 'out' => round($out, 2), 'net' => round($in - $out, 2)];
    }

    /**
     * Derived current balance of a bank account — always the full lifetime of
     * the account, never one session's slice. See bankActivity().
     */
    public function bankBalance(BankAccount $account): float
    {
        $income = (float) $account->transactions()->type(AccountTransaction::TYPE_INCOME)->sum('amount');
        $expense = (float) $account->transactions()->type(AccountTransaction::TYPE_EXPENSE)->sum('amount');
        $in = (float) AccountTransfer::where('to_bank_account_id', $account->id)->sum('amount');
        $out = (float) AccountTransfer::where('from_bank_account_id', $account->id)->sum('amount');

        return round((float) $account->opening_balance + $income + $in - $expense - $out, 2);
    }

    /**
     * Income/expense summary.
     *
     * Narrowed EITHER by academic year or by a date range, never silently by
     * both. A session is not a slice of the calendar: last session's tuition
     * collected in January belongs to that session's profit, so summing "1 Jan
     * to 31 Dec" would post it to the wrong year. academic_year_id is stamped
     * on every transaction when it is created, so asking by year answers
     * "what did this session earn" exactly, however the dates fall.
     *
     * Pass $academicYearId for a session's figures, or $from/$to for an
     * arbitrary window (a month, a term). Passing neither covers everything.
     *
     * @return array{income:float, expense:float, net:float, income_by_head:array, expense_by_head:array}
     */
    public function summary(?string $from = null, ?string $to = null, ?int $academicYearId = null): array
    {
        $rows = AccountTransaction::with('head')
            ->when($academicYearId, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->when($from && $to, fn ($q) => $q->whereBetween('transaction_date', [$from, $to]))
            ->get();

        $income = (float) $rows->where('type', 'income')->sum('amount');
        $expense = (float) $rows->where('type', 'expense')->sum('amount');

        $byHead = fn (string $type) => $rows->where('type', $type)
            ->groupBy(fn ($t) => optional($t->head)->name ?? '—')
            ->map(fn ($g) => (float) $g->sum('amount'))
            ->sortDesc()
            ->all();

        return [
            'income' => round($income, 2),
            'expense' => round($expense, 2),
            'net' => round($income - $expense, 2),
            'income_by_head' => $byHead('income'),
            'expense_by_head' => $byHead('expense'),
        ];
    }
}
