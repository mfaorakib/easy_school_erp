<?php

namespace Modules\Fees\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\AcademicCore\Models\Student;
use Modules\Fees\Models\FeeAssignment;
use Modules\Fees\Models\FeeCarryForward;
use Modules\Fees\Services\FeeService;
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

    public function __construct(private readonly FeeService $service) {}

    public function index(Request $request)
    {
        $q = trim((string) $request->get('q'));
        $studentId = $request->integer('student_id') ?: null;
        $classId = $request->integer('class_id') ?: null;
        $sectionId = $request->integer('section_id') ?: null;

        // One combined filter bar, not two separate exclusive modes: name/
        // admission text and class/section narrow the SAME list together —
        // "she's in Class 6, name starts with Ru..." works in one search
        // instead of needing to pick one method or the other.
        $results = collect();
        if ($q !== '' || $classId) {
            $results = Student::where('is_active', true)
                ->when($q !== '', fn ($w) => $w->where(
                    fn ($w2) => $w2->where('full_name', 'like', "%$q%")->orWhere('admission_no', $q)
                ))
                ->when($classId, fn ($w) => $w->whereHas(
                    'liveRecord',
                    fn ($r) => $r->where('class_id', $classId)->when($sectionId, fn ($r2) => $r2->where('section_id', $sectionId))
                ))
                ->with(['liveRecord' => fn ($r) => $r->orderBy('roll_no')])
                ->limit(50)->get()
                ->map(function ($s) {
                    $record = $s->liveRecord->first();

                    return (object) [
                        'id' => $s->id, 'admission_no' => $s->admission_no,
                        'full_name' => $s->full_name, 'roll_no' => $record->roll_no ?? null,
                    ];
                })
                ->sortBy(fn ($r) => $r->roll_no ?? PHP_INT_MAX)
                ->values();
        }

        // Turns the picker into a worklist: reuses the same balance() the
        // ledger table below already trusts, so "who still owes money" can
        // never disagree with what collecting from them actually shows.
        // One bulk query for every listed row (not one query per row) —
        // ledgersFor() groups by student_id in PHP after a single
        // whereIn() fetch, so this stays a fixed handful of queries
        // regardless of how many students the search matches.
        $due = $this->service->totalDueFor($results->pluck('id')->all());
        $results = $results->map(function ($r) use ($due) {
            $r->due = $due[$r->id] ?? 0.0;

            return $r;
        });

        $student = $studentId ? Student::find($studentId) : null;
        $ledger = $student ? $this->service->studentLedger($student->id) : [];
        // Only carry-forwards with no fee behind them (older, note-only rows). A balance carried by the
        // Carry forward screen is a real fee in this year, so it is already in the ledger above.
        $carry = $student ? FeeCarryForward::where('student_id', $student->id)->whereNull('fee_assignment_id')->get() : collect();

        $paymentMethods = PaymentMethod::active()->get();
        $classes = SchoolClass::active()->orderBy('name')->get();
        $sections = Section::active()->orderBy('name')->get();

        return view('fees::collect.index', compact(
            'q', 'results', 'student', 'ledger', 'carry', 'paymentMethods', 'classId', 'sectionId', 'classes', 'sections'
        ));
    }

    public function collect(Request $request)
    {
        $data = $request->validate([
            'fee_assignment_id' => ['required', 'integer', 'exists:fee_assignments,id'],
            // min:0.01 — a zero-amount payment used to burn a receipt number
            // and clutter the ledger with a row that collected nothing.
            'amount' => ['required', 'numeric', 'min:0.01'],
            // decimal(12,2) columns: `fine` and `discount` had no ceiling, so a typo died with a 500.
            'fine' => ['nullable', 'numeric', 'min:0', 'max:9999999.99'],
            'discount' => ['nullable', 'numeric', 'min:0', 'max:9999999.99'],
            'method' => ['required', 'string', 'max:30'],
            // A payment cannot have been received in the future; without this
            // a typo'd year silently broke every month-based report.
            'paid_on' => ['required', 'date', 'before_or_equal:today'],
            'reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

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
            ->with('status', 'Payment collected.');
    }
}
