@extends('layouts.admin')
@section('title', __('ui.fee_collect'))

@section('content')
<x-ui.page-head :title="__('ui.fee_collect')">
    @can('fees.view')
        <a href="{{ route('fees.payments.index') }}" class="btn btn-ghost"><i class="fa-solid fa-receipt" aria-hidden="true"></i>{{ __('ui.receipts') }}</a>
        <a href="{{ route('fees.fines.index') }}" class="btn btn-ghost"><i class="fa-solid fa-gavel" aria-hidden="true"></i>{{ __('ui.student_fines') }}</a>
    @endcan
</x-ui.page-head>

{{-- Find the student: name / admission no, and/or class + section --}}
<x-ui.table :paginator="$results" :search="__('a4.collect_search_ph')" :empty="$searched ? null : __('a4.collect_search_hint')">
    <x-slot:filters>
        <x-form.select name="class_id" :options="$classes" :value="$classId" :placeholder="__('ui.classes').': '.__('ui.all')" />
        <x-form.select name="section_id" :options="$sections" :value="$sectionId" :placeholder="__('ui.sections').': '.__('ui.all')" />
    </x-slot:filters>
    <x-slot:head>
        <th class="col-num">{{ __('a4.roll') }}</th>
        <th>{{ __('ui.admission_no') }}</th>
        <th>{{ __('ui.name') }}</th>
        <th class="col-num">{{ __('ui.due') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>
    @foreach($results as $r)
        <x-ui.tr :loop="$loop" :row="$r" :class="$student && $student->id === $r->id ? 'is-selected' : ''">
            <td class="col-num">{{ $r->roll_no ?? '—' }}</td>
            <td>{{ $r->admission_no }}</td>
            <td><div class="ui-cell-title">{{ $r->full_name }}</div></td>
            <td class="col-num">
                @if($r->due > 0)
                    <x-ui.badge tone="danger" :label="number_format($r->due, 2)" />
                @else
                    <x-ui.badge status="paid" :label="__('a4.st_paid')" />
                @endif
            </td>
            <td class="ui-actions-cell">
                <x-ui.row-actions :view="request()->fullUrlWithQuery(['student_id' => $r->id, 'assignment_id' => null, 'page' => null])" view-can="fees.view" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>

@if($student)
    <x-ui.table :title="$student->full_name.' · '.__('ui.admission_no').' '.$student->admission_no" :empty="__('a4.no_fees_assigned')">
        {{-- Every receipt this student has (bulk print page: one per page or two per A4 page, or a PDF). --}}
        <x-slot:toolbar>
            @can('fees.view')
                <a href="{{ route('fees.payments.receipts.print', ['scope' => 'student', 'student_id' => $student->id]) }}" target="_blank" rel="noopener" data-turbo="false" class="btn btn-sm btn-ghost">
                    <i class="fa-solid fa-print" aria-hidden="true"></i>{{ __('p3.student_receipts') }}
                </a>
            @endcan
        </x-slot:toolbar>
        <x-slot:head>
            <th>{{ __('a4.fee') }}</th>
            <th class="col-num">{{ __('ui.amount') }}</th>
            <th class="col-num">{{ __('a4.discount') }}</th>
            <th class="col-num">{{ __('ui.paid') }}</th>
            <th class="col-num">{{ __('ui.due') }}</th>
            @if($autoLateFine)<th class="col-num">{{ __('a4.fine') }}</th>@endif
            <th>{{ __('ui.status') }}</th>
            <th class="col-actions">{{ __('ui.actions') }}</th>
        </x-slot:head>
        @foreach($ledger as $row)
            @php($b = $row['balance'])
            @php($a = $row['assignment'])
            <x-ui.tr :loop="$loop" :row="$a" :class="$selected && $selected['assignment']->id === $a->id ? 'is-selected' : ''">
                {{-- the master may be soft-deleted; optional chaining keeps the page rendering --}}
                <td><div class="ui-cell-title">{{ $a->master?->type?->name ?? '—' }}</div><div class="ui-cell-sub">{{ $a->master?->group?->name ?? '—' }}</div></td>
                <td class="col-num">{{ number_format($b['amount'], 2) }}</td>
                <td class="col-num">{{ number_format($b['discount'], 2) }}</td>
                <td class="col-num">{{ number_format($b['paid'], 2) }}</td>
                <td class="col-num"><strong>{{ number_format($b['due'], 2) }}</strong></td>
                @if($autoLateFine)<td class="col-num">{{ number_format($b['fineDue'], 2) }}</td>@endif
                <td><x-ui.badge :status="$b['status']" /></td>
                <td class="ui-actions-cell">
                    <x-ui.row-actions :name="$a->master?->type?->name">
                        @can('fees.collect')
                            <a href="{{ request()->fullUrlWithQuery(['student_id' => $student->id, 'assignment_id' => $a->id]) }}#collect" class="ui-act is-extra" title="{{ __('ui.collect') }}">
                                <i class="fa-solid fa-hand-holding-dollar" aria-hidden="true"></i><span>{{ __('ui.collect') }}</span>
                            </a>
                        @elsecan('fees.discounts.apply')
                            {{-- No right to take money, but may reduce the fee: this is how they pick which fee to adjust. --}}
                            <a href="{{ request()->fullUrlWithQuery(['student_id' => $student->id, 'assignment_id' => $a->id]) }}#discounts" class="ui-act is-extra" title="{{ __('p12.reduce_fee') }}">
                                <i class="fa-solid fa-tags" aria-hidden="true"></i><span>{{ __('p12.reduce_fee') }}</span>
                            </a>
                        @endcan
                    </x-ui.row-actions>
                </td>
            </x-ui.tr>
        @endforeach
    </x-ui.table>

    @if($selected)
        @php($sb = $selected['balance'])
        @php($sa = $selected['assignment'])
        <div class="card" id="collect">
            @can('fees.collect')
                <h3 style="margin-top:0">{{ __('a4.collect_payment') }} — {{ $sa->master?->type?->name ?? '—' }}</h3>
            @else
                <h3 style="margin-top:0">{{ $sa->master?->type?->name ?? '—' }}</h3>
                <p class="ui-cell-sub" style="margin:0">{{ __('a4.balance_due', ['amount' => number_format($sb['due'], 2)]) }}</p>
            @endcan

            @if($sb['due'] > 0)
                @can('fees.collect')
                    <x-form :card="false" :action="route('fees.collect.pay')" :submit="__('ui.collect')" data-ref-toggle>
                        <input type="hidden" name="fee_assignment_id" value="{{ $sa->id }}">
                        {{-- One token per rendered form: a double click repeats it (collapsed to one receipt), a later instalment gets a fresh one. --}}
                        <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">

                        <x-form.input name="amount" type="number" :label="__('ui.amount')" :value="$sb['due']" required
                                      step="0.01" min="0.01" max="9999999.99" :hint="__('a4.balance_due', ['amount' => number_format($sb['due'], 2)])" col="3" />
                        {{-- The automatic late fine: pre-filled and offered only while the school has Automatic late fines on (Fees → Fee rules). --}}
                        @if($autoLateFine)
                            <x-form.input name="fine" type="number" :label="__('a4.fine')" :value="$sb['fineDue']"
                                          step="0.01" min="0" max="9999999.99" col="3" />
                        @endif
                        <x-form.input name="paid_on" type="date" :label="__('ui.date')" :value="now()->toDateString()" required
                                      min="2000-01-02" :max="now()->toDateString()" col="3" />
                        <x-form.select name="method" :label="__('a4.pay_method')" :options="$methods" required :blank="false" col="3" />
                        <x-form.input name="reference" :label="__('ui.transaction_reference')" maxlength="100"
                                      :hint="__('a4.reference_hint')" wrapper="js-ref-field" col="6" />
                        <x-form.input name="note" :label="__('a4.note')" maxlength="255" col="6" />
                    </x-form>
                @endcan
            @else
                <p class="ui-cell-sub" style="margin:0">{{ __('a4.fully_paid') }}</p>
            @endif
        </div>

        {{-- Reduce this student's fee: its own right (fees.discounts.apply), separate from taking money. --}}
        @can('fees.discounts.apply')
            <div class="card" id="discounts">
                <h3 style="margin-top:0">{{ __('a4.discounts_on_fee') }}</h3>
                @foreach($sa->discounts as $d)
                    <div style="display:flex;flex-wrap:wrap;align-items:center;gap:.4rem .75rem;margin:0 0 .5rem">
                        <form method="POST" action="{{ route('fees.assignments.discounts.detach', [$sa, $d]) }}"
                              data-confirm="{{ __('ui.detach') }}?" style="display:inline-block;margin:0">
                            @csrf @method('DELETE')
                            <span class="ui-badge is-info">{{ $d->name }}
                                <button type="submit" class="ui-act is-delete" style="min-height:0;padding:0 .3rem" title="{{ __('ui.detach') }}" aria-label="{{ __('ui.detach') }}"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
                            </span>
                        </form>
                        <span class="ui-cell-sub">
                            {{ $d->pivot->reason }}
                            @if($d->pivot->reference_name) · {{ __('p12.reference_short') }}: {{ $d->pivot->reference_name }}@endif
                            @if($d->pivot->applied_by && ($appliedBy[$d->pivot->applied_by] ?? null)) · {{ __('p12.applied_by') }}: {{ $appliedBy[$d->pivot->applied_by] }}@endif
                        </span>
                    </div>
                @endforeach
                @if($discounts->isNotEmpty())
                    <x-form :card="false" :action="route('fees.assignments.discounts.attach', $sa)" :submit="__('ui.attach')">
                        <x-form.select name="fee_discount_id" :label="__('a4.discount')" :options="$discounts" required col="4" />
                        <x-form.input name="reason" :label="__('ui.reason')" required maxlength="500" col="4" />
                        <x-form.input name="reference_name" :label="__('p12.reference_name')" maxlength="150"
                                      :hint="__('p12.reference_hint')" col="4" />
                    </x-form>
                @endif
            </div>
        @endcan

        <x-ui.table :title="__('a4.payments_for_fee')" :empty="__('a4.no_payments_yet')">
            <x-slot:head>
                <th>{{ __('ui.receipt') }}</th>
                <th>{{ __('ui.date') }}</th>
                <th class="col-num">{{ __('ui.amount') }}</th>
                <th>{{ __('a4.pay_method') }}</th>
                <th class="col-actions">{{ __('ui.actions') }}</th>
            </x-slot:head>
            @foreach($payments as $p)
                <x-ui.tr :loop="$loop" :row="$p">
                    <td><div class="ui-cell-title">{{ $p->receipt_no }}</div></td>
                    <td>{{ $p->paid_on?->format('d M Y') }}</td>
                    <td class="col-num">{{ number_format($p->amount, 2) }}</td>
                    <td>{{ $p->method }}@if($p->reference)<div class="ui-cell-sub">{{ $p->reference }}</div>@endif</td>
                    <td class="ui-actions-cell"><x-ui.row-actions :view="route('fees.payments.receipt', $p)" view-can="fees.view" /></td>
                </x-ui.tr>
            @endforeach
        </x-ui.table>
    @endif

    @if($carry->isNotEmpty())
        <x-ui.table :title="__('a4.carried_forward')">
            <x-slot:head>
                <th>{{ __('a4.from_year') }}</th>
                <th class="col-num">{{ __('ui.amount') }}</th>
                <th class="col-num">{{ __('ui.paid') }}</th>
                <th>{{ __('a4.note') }}</th>
            </x-slot:head>
            @foreach($carry as $c)
                <x-ui.tr :loop="$loop" :row="$c">
                    <td>#{{ $c->from_year_id ?? '—' }}</td>
                    <td class="col-num">{{ number_format($c->amount, 2) }}</td>
                    <td class="col-num">{{ number_format($c->paid, 2) }}</td>
                    <td>{{ $c->note ?: '—' }}</td>
                </x-ui.tr>
            @endforeach
        </x-ui.table>
    @endif
@endif
@endsection

@push('scripts')
<script>
/* Cash has no transaction reference; every other method needs one. The server enforces it too. */
(function () {
    function sync(form) {
        var sel = form.querySelector('select[name="method"]');
        var wrap = form.querySelector('.js-ref-field');
        if (!sel || !wrap) return;
        var cash = (sel.value || '').trim().toLowerCase() === 'cash';
        wrap.hidden = cash;
        var input = wrap.querySelector('input');
        if (input) { input.disabled = cash; if (cash) input.value = ''; }
    }
    document.querySelectorAll('form[data-ref-toggle]').forEach(function (form) {
        sync(form);
        form.addEventListener('change', function (e) { if (e.target.name === 'method') sync(form); });
    });
})();
</script>
@endpush
