<?php

namespace Modules\Payroll\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use App\Support\TableExporter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Models\BankAccount;
use Modules\HumanResource\Models\Staff;
use Modules\Payroll\Models\Payslip;
use Modules\Payroll\Models\StaffExtraPayment;
use Modules\Payroll\Services\ExtraPayService;

/**
 * Extra-duty pay: exam duty, proxy classes, notebook checks, extra classes, overtime, bonuses.
 *
 * Most rows are raised automatically (an attended duty ...); this screen lists them, adds hand-made ones, edits
 * a row while it is still pending, cancels one, pays one on its own ("pay now") or adds it to a payslip.
 *
 * Money rules: only a pending or cancelled row can be deleted (a row that is on a payslip or paid is a money
 * row — cancel it first, or it stays); a paid row can never be cancelled or edited.
 */
class ExtraPaymentController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:payroll.view', only: ['index', 'show', 'export']),
            new Middleware('permission:payroll.create', only: ['create', 'store']),
            new Middleware('permission:payroll.edit', only: ['edit', 'update', 'cancel', 'pay', 'toPayslip']),
            new Middleware('permission:payroll.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    public function __construct(private readonly ExtraPayService $service) {}

    protected function trashModel(): string
    {
        return StaffExtraPayment::class;
    }

    protected function trashName(Model $model): string
    {
        return ($model->staff?->full_name ?? '#'.$model->staff_id).' — '.number_format((float) $model->amount, 2);
    }

    public function index(Request $request)
    {
        $filtered = fn () => $this->filtered($request);

        $extras = $this->scopeTrash($filtered()->with('staff'), $request)
            ->orderByDesc('pay_date')->orderByDesc('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        // "Add to payslip" is offered only where an unpaid payslip for that staff member and month already exists.
        $slips = collect();
        $pending = $extras->getCollection()->filter(fn (StaffExtraPayment $e) => $e->isPending() && ! $e->trashed());
        if ($pending->isNotEmpty()) {
            $slips = Payslip::allYears()->where('status', Payslip::STATUS_GENERATED)
                ->whereIn('staff_id', $pending->pluck('staff_id')->unique())
                ->whereIn('period', $pending->map(fn ($e) => $e->pay_date->format('Y-m'))->unique())
                ->get(['id', 'staff_id', 'period'])->keyBy(fn ($p) => $p->staff_id.'|'.$p->period);
        }

        // What the current filters add up to (not just this page).
        $totals = $this->scopeTrash($filtered(), $request)->reorder()
            ->selectRaw('status, COUNT(*) as n, SUM(amount) as total')->groupBy('status')->get()->keyBy('status');

        return view('payroll::extras.index', [
            'extras' => $extras,
            'slips' => $slips,
            'totals' => $totals,
            'staffOptions' => $this->staffOptions(),
            'kinds' => $this->kindOptions(),
            'statuses' => $this->statusOptions(),
        ]);
    }

    public function show(StaffExtraPayment $extra)
    {
        $extra->load(['staff.designation', 'payslip', 'bankAccount', 'recorder']);

        $slip = $extra->isPending()
            ? Payslip::allYears()->where('status', Payslip::STATUS_GENERATED)->where('staff_id', $extra->staff_id)->where('period', $extra->pay_date->format('Y-m'))->first()
            : null;

        return view('payroll::extras.show', [
            'extra' => $extra,
            'slip' => $slip,
            'source' => $extra->source_type ? $this->sourceLabel($extra) : null,
            'bankAccounts' => $this->bankOptions(),
            'kinds' => $this->kindOptions(),
        ]);
    }

    public function create(Request $request)
    {
        return view('payroll::extras.form', $this->formData(new StaffExtraPayment([
            'staff_id' => $request->integer('staff_id') ?: null,
            'pay_date' => now()->toDateString(),
            'kind' => $request->query('kind'),
            'quantity' => 1,
        ])));
    }

    public function store(Request $request): RedirectResponse
    {
        $extra = $this->service->create($this->validated($request));

        return redirect()->route('payroll.extras.show', $extra)->with('status', __('p8.extra_saved'));
    }

    public function edit(StaffExtraPayment $extra)
    {
        if (! $extra->isEditable()) {
            return redirect()->route('payroll.extras.show', $extra)->with('error', __('p8.only_pending_editable'));
        }

        return view('payroll::extras.form', $this->formData($extra));
    }

    public function update(Request $request, StaffExtraPayment $extra): RedirectResponse
    {
        $this->service->update($extra, $this->validated($request, $extra));

        return redirect()->route('payroll.extras.show', $extra)->with('status', __('p8.extra_updated'));
    }

    public function cancel(Request $request, StaffExtraPayment $extra): RedirectResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);

        $this->service->cancel($extra, $data['reason'] ?? null);

        return redirect()->route('payroll.extras.show', $extra)->with('status', __('p8.extra_cancelled'));
    }

    /** Pay this one on its own, now. */
    public function pay(Request $request, StaffExtraPayment $extra): RedirectResponse
    {
        $data = $request->validate([
            'payment_method' => ['required', Rule::in(['cash', 'bank', 'cheque'])],
            'bank_account_id' => [
                Rule::requiredIf($request->input('payment_method') === 'bank'), 'nullable', 'integer',
                Rule::exists('bank_accounts', 'id')->whereNull('deleted_at'),
            ],
            'paid_on' => ['nullable', 'date', 'after_or_equal:2000-01-01', 'before_or_equal:today'],
        ], ['bank_account_id.required' => __('a3.choose_bank_account')]);

        $this->service->payNow(
            $extra,
            $data['payment_method'],
            $data['payment_method'] === 'bank' ? ($data['bank_account_id'] ?? null) : null,
            $data['paid_on'] ?? null,
        );

        return redirect()->route('payroll.extras.show', $extra)->with('status', __('p8.extra_paid'));
    }

    /** Put this (pending) row on the unpaid payslip of its month. */
    public function toPayslip(StaffExtraPayment $extra): RedirectResponse
    {
        $slip = Payslip::allYears()->where('status', Payslip::STATUS_GENERATED)
            ->where('staff_id', $extra->staff_id)->where('period', $extra->pay_date->format('Y-m'))->first();

        if (! $slip || ! $extra->isPending()) {
            throw ValidationException::withMessages(['payslip' => __('p8.no_unpaid_payslip')]);
        }

        $this->service->addToPayslip($slip, collect([$extra]));

        return redirect()->route('payroll.payslips.show', $slip)->with('status', __('p8.extra_added_to_payslip', ['period' => $slip->period]));
    }

    public function destroy(StaffExtraPayment $extra): RedirectResponse
    {
        if ($reason = $this->deleteBlocker($extra)) {
            return back()->with('error', $reason);
        }

        $name = $this->trashName($extra->load('staff'));
        $extra->delete();

        return redirect()->route('payroll.extras.index')->with('status', __('kit.trashed', ['name' => $name]));
    }

    /** Bulk delete keeps the same guard as a single delete. */
    protected function bulkDelete(Model $model): void
    {
        if ($reason = $this->deleteBlocker($model)) {
            throw ValidationException::withMessages(['ids' => $reason]);
        }

        $model->delete();
    }

    /** A row on a payslip or already paid is a money row: it is cancelled (pending / in a payslip) or kept, never silently deleted. */
    protected function deleteBlocker(Model $model): ?string
    {
        return in_array($model->status, [StaffExtraPayment::STATUS_IN_PAYSLIP, StaffExtraPayment::STATUS_PAID], true)
            ? __('p8.extra_money_locked')
            : null;
    }

    /** Paid money never disappears for good. */
    protected function beforeForceDelete(Model $model): void
    {
        if ($model->status === StaffExtraPayment::STATUS_PAID) {
            throw ValidationException::withMessages(['ids' => __('p8.extra_money_locked')]);
        }
    }

    public function export(Request $request, string $format, TableExporter $exporter)
    {
        abort_unless(in_array($format, ['csv', 'excel', 'pdf'], true), 404);

        $rows = $this->filtered($request)->with('staff')->orderBy('pay_date')->orderBy('id')->limit(5000)->get()
            ->map(fn (StaffExtraPayment $e) => [
                $e->pay_date?->format('Y-m-d'),
                $e->staff?->full_name,
                __('p8.kind_'.$e->kind),
                $e->description,
                rtrim(rtrim(number_format((float) $e->quantity, 2, '.', ''), '0'), '.'),
                number_format((float) $e->rate, 2, '.', ''),
                number_format((float) $e->amount, 2, '.', ''),
                __('p8.status_'.$e->status),
                $e->paid_on?->format('Y-m-d'),
            ])->all();

        return $exporter->{$format}(__('p8.extra_duties'), [
            __('ui.date'), __('ui.staff'), __('p8.kind'), __('ui.description'), __('ui.quantity'), __('p8.rate'), __('ui.amount'), __('ui.status'), __('p8.paid_on'),
        ], $rows);
    }

    /** The list's query, shared by the page, its totals and its export. */
    private function filtered(Request $request): Builder
    {
        $from = $this->date($request->query('from'));
        $to = $this->date($request->query('to'));

        return StaffExtraPayment::query()
            ->when($request->integer('staff_id'), fn ($q, $v) => $q->where('staff_id', $v))
            ->when(in_array($request->query('kind'), StaffExtraPayment::KINDS, true), fn ($q) => $q->where('kind', $request->query('kind')))
            ->when(in_array($request->query('status'), StaffExtraPayment::STATUSES, true), fn ($q) => $q->where('status', $request->query('status')))
            ->between($from, $to)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['staff.full_name', 'staff.staff_no', 'description']));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?StaffExtraPayment $extra = null): array
    {
        // A row raised from a duty / proxy class / notebook check keeps its person and kind.
        $fromSource = (bool) $extra?->source_id;

        return $request->validate([
            'staff_id' => $fromSource ? ['prohibited'] : ['required', 'integer', Rule::exists('staff', 'id')->whereNull('deleted_at')],
            'kind' => $fromSource ? ['prohibited'] : ['required', Rule::in(StaffExtraPayment::KINDS)],
            'pay_date' => ['required', 'date', 'after_or_equal:2000-01-01', 'before_or_equal:today'],
            'description' => ['nullable', 'string', 'max:255'],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:99999', 'decimal:0,2'],
            'rate' => ['nullable', 'numeric', 'min:0', 'max:9999999.99', 'decimal:0,2'],
            'amount' => ['nullable', 'numeric', 'gt:0', 'max:9999999.99', 'decimal:0,2'],
            'override_reason' => ['nullable', 'string', 'max:255'],
        ], [
            'staff_id.prohibited' => __('p8.locked_source_row'),
            'kind.prohibited' => __('p8.locked_source_row'),
            'pay_date.before_or_equal' => __('p8.date_not_future'),
        ]);
    }

    /** @return array<string, mixed> */
    private function formData(StaffExtraPayment $extra): array
    {
        return [
            'extra' => $extra,
            'staffOptions' => $this->staffOptions(),
            'kinds' => $this->kindOptions(),
            'rates' => app(\Modules\Payroll\Services\ExtraPayRates::class)->all(),
        ];
    }

    private function sourceLabel(StaffExtraPayment $extra): string
    {
        return __('p8.source_'.($extra->kind)).' #'.$extra->source_id;
    }

    /** @return array<int, string> */
    private function staffOptions(): array
    {
        return Staff::where('is_active', true)->orderBy('full_name')->get(['id', 'full_name', 'staff_no'])
            ->mapWithKeys(fn ($s) => [$s->id => $s->full_name.($s->staff_no ? ' ('.$s->staff_no.')' : '')])->all();
    }

    /** @return array<string, string> */
    private function kindOptions(): array
    {
        return collect(StaffExtraPayment::KINDS)->mapWithKeys(fn ($k) => [$k => __('p8.kind_'.$k)])->all();
    }

    /** @return array<string, string> */
    private function statusOptions(): array
    {
        return collect(StaffExtraPayment::STATUSES)->mapWithKeys(fn ($s) => [$s => __('p8.status_'.$s)])->all();
    }

    private function bankOptions()
    {
        return BankAccount::active()->orderBy('bank_name')->get()
            ->mapWithKeys(fn ($b) => [$b->id => $b->bank_name.($b->account_name ? ' — '.$b->account_name : '')]);
    }

    private function date(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && strtotime($value) !== false ? $value : null;
    }
}
