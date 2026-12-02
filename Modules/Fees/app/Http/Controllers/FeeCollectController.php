<?php

namespace Modules\Fees\Http\Controllers;

use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\ValidationException;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\AcademicCore\Models\Student;
use Modules\Fees\Models\FeeAssignment;
use Modules\Fees\Models\FeeCarryForward;
use Modules\Fees\Models\FeeDiscount;
use Modules\Fees\Models\FeePayment;
use Modules\Fees\Services\FeeRules;
use Modules\Fees\Services\FeeService;
use Modules\Fees\Support\PaymentChannel;
use Modules\Settings\Models\PaymentMethod;

class FeeCollectController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:fees.view', only: ['index']),
            new Middleware('permission:fees.collect', only: ['collect']),
        ];
    }

    public function __construct(private readonly FeeService $service, private readonly FeeRules $rules) {}

    public function index(Request $request)
    {
        $q = trim((string) $request->query('q'));
        $studentId = $request->integer('student_id') ?: null;
        $classId = $request->integer('class_id') ?: null;
        $sectionId = $request->integer('section_id') ?: null;

        // One combined filter bar, not two separate exclusive modes: name/
        // admission text and class/section narrow the SAME list together —
        // "she's in Class 6, name starts with Ru..." works in one search.
        // The list is paginated; it only fills once something is searched for,
        // so the page does not open on every student of the school.
        $searched = $q !== '' || $classId;
        if ($searched) {
            $results = Student::where('is_active', true)
                ->tap(fn ($w) => TableQuery::search($w, $request, ['full_name', 'admission_no']))
                ->when($classId, fn ($w) => $w->whereHas(
                    'liveRecord',
                    fn ($r) => $r->where('class_id', $classId)->when($sectionId, fn ($r2) => $r2->where('section_id', $sectionId))
                ))
                ->with(['liveRecord' => fn ($r) => $r->orderBy('roll_no')])
                ->orderBy('full_name')
                ->paginate(TableQuery::perPage($request, 10))
                ->withQueryString();

            // Turns the picker into a worklist: reuses the same balance() the
            // ledger table below already trusts. One bulk query for the listed
            // page (ledgersFor() groups after a single whereIn() fetch).
            $due = $this->service->totalDueFor($results->getCollection()->pluck('id')->all());
            $results->getCollection()->transform(function ($s) use ($due) {
                $s->due = $due[$s->id] ?? 0.0;
                $s->roll_no = $s->liveRecord->first()->roll_no ?? null;

                return $s;
            });
        } else {
            $results = new LengthAwarePaginator([], 0, 10, 1, ['path' => url()->current()]);
        }

        $student = $studentId ? Student::find($studentId) : null;
        $ledger = $student ? $this->service->studentLedger($student->id) : [];
        // Only carry-forwards with no fee behind them (older, note-only rows). A balance carried by the
        // Carry forward screen is a real fee in this year, so it is already in the ledger above.
        $carry = $student ? FeeCarryForward::where('student_id', $student->id)->whereNull('fee_assignment_id')->get() : collect();

        // The fee being collected: the one picked in the ledger, else the first that still owes something.
        $selected = null;
        if ($ledger) {
            $selected = collect($ledger)->first(fn ($row) => $row['assignment']->id === $request->integer('assignment_id'))
                ?? collect($ledger)->first(fn ($row) => $row['balance']['due'] > 0);
        }

        $methods = PaymentMethod::active()->pluck('name', 'name');

        // Who applied each discount on the fee being looked at (the pivot only holds the user id).
        $appliedBy = $selected
            ? \App\Models\User::whereIn('id', $selected['assignment']->discounts->pluck('pivot.applied_by')->filter()->unique())->pluck('name', 'id')
            : collect();

        return view('fees::collect.index', [
            'q' => $q,
            'searched' => $searched,
            'results' => $results,
            'student' => $student,
            'ledger' => $ledger,
            'selected' => $selected,
            'carry' => $carry,
            'appliedBy' => $appliedBy,
            'autoLateFine' => $this->rules->autoLateFine(),
            'payments' => $selected ? $selected['assignment']->payments()->with('receiver')->latest('id')->get() : collect(),
            'methods' => $methods->isEmpty() ? collect(['Cash' => 'Cash']) : $methods,
            'discounts' => FeeDiscount::where('is_active', true)->orderBy('name')->get()
                ->mapWithKeys(fn ($d) => [$d->id => $d->name.' ('.($d->amount_type === 'percentage' ? rtrim(rtrim(number_format((float) $d->amount, 2), '0'), '.').'%' : number_format((float) $d->amount, 2)).')']),
            'classId' => $classId,
            'sectionId' => $sectionId,
            'classes' => SchoolClass::active()->orderBy('name')->pluck('name', 'id'),
            'sections' => Section::active()->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function collect(Request $request)
    {
        $data = $request->validate([
            'fee_assignment_id' => ['required', 'integer', 'exists:fee_assignments,id'],
            // min:0.01 — a zero-amount payment used to burn a receipt number
            // and clutter the ledger with a row that collected nothing.
            'amount' => ['required', 'numeric', 'min:0.01', 'max:9999999.99'],
            // decimal(12,2) columns: `fine` and `discount` had no ceiling, so a typo died with a 500.
            'fine' => ['nullable', 'numeric', 'min:0', 'max:9999999.99'],
            'discount' => ['nullable', 'numeric', 'min:0', 'max:9999999.99'],
            'method' => ['required', 'string', 'max:30'],
            // A payment cannot have been received in the future; without this
            // a typo'd year silently broke every month-based report.
            'paid_on' => ['required', 'date', 'before_or_equal:today', 'after:2000-01-01'],
            'reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:255'],
            // One-off token of the form that was rendered (QA F-1): the same token twice is a double click.
            'idempotency_key' => ['nullable', 'string', 'max:64'],
        ]);

        // The same form submitted twice (a double click): show the receipt already issued
        // instead of failing the overpayment check against the balance the first one just paid.
        if (filled($data['idempotency_key'] ?? null)
            && ($seen = FeePayment::withTrashed()->where('idempotency_key', $data['idempotency_key'])->first())) {
            return redirect()->route('fees.payments.receipt', $seen)->with('status', __('a4.payment_already_recorded'));
        }

        // QA A-5/A-6: cash has no transaction reference to quote; every other
        // method (bank, mobile banking, cheque ...) must say which transaction it was.
        if (PaymentChannel::isCash($data['method'])) {
            $data['reference'] = null;
        } elseif (blank($data['reference'] ?? null)) {
            throw ValidationException::withMessages(['reference' => __('a4.reference_required', ['method' => $data['method']])]);
        }

        $assignment = FeeAssignment::findOrFail($data['fee_assignment_id']);

        // Overpayment guard: a mistyped 50000 for 5000 used to be accepted in
        // full, with the excess untracked (no advance/credit exists yet), so
        // the student's extra money simply vanished from the ledger. Compare
        // against what is actually outstanding — tuition due plus any fine
        // being collected on this receipt.
        $balance = $this->service->balance($assignment);
        $maxPayable = round((float) $balance['due'] + (float) ($data['fine'] ?? 0) - (float) ($data['discount'] ?? 0), 2);

        if ((float) $data['amount'] > $maxPayable) {
            return back()
                ->withInput()
                ->withErrors(['amount' => "Amount exceeds the outstanding balance ({$maxPayable}). Collect that amount or less."]);
        }

        $payment = $this->service->collect($assignment, $data);

        return redirect()
            ->route('fees.payments.receipt', $payment)
            ->with('status', $payment->wasRecentlyCreated ? __('a4.payment_collected') : __('a4.payment_already_recorded'));
    }
}
