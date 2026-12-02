@extends('layouts.admin')
@section('title', __('ui.stipend_awards'))

@section('content')
<x-ui.page-head :title="($award->student?->full_name ?? '—').' — '.($award->program?->name ?? '—')" :back="route('fees.stipends.awards.index')">
    @can('stipends.manage')
        <a href="{{ route('fees.stipends.awards.edit', $award) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail :items="[
    __('ui.stipend_source') => $award->program ? __('ui.stipend_source_'.$award->program->source) : null,
    __('ui.stipend_funder') => $award->program?->funder,
    __('ui.stipend_instalment') => number_format($award->instalmentAmount(), 2),
    __('ui.stipend_paid_total') => number_format($award->paidTotal(), 2),
    __('ui.stipend_payee') => trim(($award->payee_name ?? '').' '.($award->payee_account ? '('.$award->payee_method.' '.$award->payee_account.')' : '')),
]">
    <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :status="$award->status" /></dd></div>
</x-ui.detail>

@can('stipends.disburse')
@if($award->status === 'active')
<div class="card">
    <h3 style="margin-top:0">{{ __('ui.stipend_disburse') }}</h3>
    <x-form :card="false" :action="route('fees.stipends.awards.disburse', $award)" :submit="__('ui.stipend_disburse')" data-ref-toggle>
        {{-- One token per rendered form: a double click repeats it (one payment), a real next payment gets a fresh one. --}}
        <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
        <x-form.input name="amount" type="number" :label="__('ui.amount')" :value="$award->instalmentAmount()" step="0.01" min="0.01"
                      :max="$award->instalmentAmount() > 0 ? $award->instalmentAmount() : 9999999.99"
                      :hint="__('a4.stp_amount_hint', ['max' => number_format($award->instalmentAmount(), 2)])" col="3" />
        <x-form.input name="period" :label="__('ui.stipend_period')" maxlength="40" placeholder="Q1 2026" :hint="__('a4.stp_period_hint')" col="3" />
        <x-form.input name="paid_on" type="date" :label="__('ui.date')" :value="now()->toDateString()" required min="2000-01-02" :max="now()->toDateString()" col="3" />
        <x-form.select name="method" :label="__('a4.pay_method')" :options="$methods" required :blank="false" col="3" />
        <x-form.input name="reference" :label="__('ui.reference')" maxlength="100" :hint="__('a4.reference_hint')" wrapper="js-ref-field" col="6" />
        <x-form.input name="note" :label="__('a4.note')" maxlength="500" col="6" />
    </x-form>
</div>
@endif
@endcan

<x-ui.table :paginator="$disbursements" :title="__('a4.stipend_payments')" :per-page="false" :empty="__('ui.no_records')">
    <x-slot:head>
        <th>{{ __('ui.date') }}</th>
        <th>{{ __('ui.stipend_period') }}</th>
        <th class="col-num">{{ __('ui.amount') }}</th>
        <th>{{ __('a4.pay_method') }}</th>
        <th>{{ __('ui.by') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>
    @foreach($disbursements as $d)
        <x-ui.tr :loop="$loop" :row="$d">
            <td>{{ $d->paid_on?->format('d M Y') }}@if($d->trashed())<div><x-ui.badge tone="danger" :label="__('a4.voided')" /></div>@endif</td>
            <td>{{ $d->period ?? '—' }}</td>
            <td class="col-num"><strong>{{ number_format((float) $d->amount, 2) }}</strong></td>
            <td>{{ $d->method }}@if($d->reference)<div class="ui-cell-sub">{{ $d->reference }}</div>@endif @if($d->trashed() && $d->void_reason)<div class="ui-cell-sub">{{ $d->void_reason }}</div>@endif</td>
            <td>{{ $d->payer?->name ?? '—' }}</td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :delete="route('fees.stipends.disbursements.destroy', $d)" delete-can="stipends.manage"
                    :restore="route('fees.stipends.disbursements.restore', $d->id)"
                    :force="route('fees.stipends.disbursements.force', $d->id)"
                    :trashed="$d->trashed()" :name="number_format((float) $d->amount, 2).($d->period ? ' ('.$d->period.')' : '')" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection

@push('scripts')
<script>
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
