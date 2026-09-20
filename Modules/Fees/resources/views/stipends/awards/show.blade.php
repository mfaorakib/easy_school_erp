@extends('layouts.admin')
@section('title', __('ui.stipend_awards'))

@section('content')
<div class="page-head"><h1>{{ $award->student?->full_name ?? '—' }} — {{ $award->program?->name ?? '—' }}</h1>
    <a href="{{ route('fees.stipends.awards.index') }}" class="btn btn-ghost">{{ __('ui.back') }}</a></div>

@if($errors->any())
    <div class="card" style="border-color:#dc2626;color:#b91c1c;margin-bottom:1rem">{{ $errors->first() }}</div>
@endif

<div class="card" style="margin-bottom:1rem">
    <div class="grid">
        <div><small>{{ __('ui.stipend_source') }}</small><br>
            <strong>{{ $award->program ? __('ui.stipend_source_'.$award->program->source) : '—' }}</strong></div>
        <div><small>{{ __('ui.stipend_funder') }}</small><br><strong>{{ $award->program?->funder ?? '—' }}</strong></div>
        <div><small>{{ __('ui.stipend_instalment') }}</small><br><strong>{{ number_format($award->instalmentAmount(), 2) }}</strong></div>
        <div><small>{{ __('ui.stipend_paid_total') }}</small><br><strong>{{ number_format($award->paidTotal(), 2) }}</strong></div>
        <div><small>{{ __('ui.status') }}</small><br><strong>{{ $award->status }}</strong></div>
        <div><small>{{ __('ui.stipend_payee') }}</small><br>
            <strong>{{ $award->payee_name ?? '—' }}</strong>
            @if($award->payee_account)<br><small>{{ $award->payee_method }} {{ $award->payee_account }}</small>@endif</div>
    </div>
</div>

@can('stipends.disburse')
@if($award->status === 'active')
<div class="card" style="margin-bottom:1rem">
    <h3 style="margin-top:0">{{ __('ui.stipend_disburse') }}</h3>
    <form method="POST" action="{{ route('fees.stipends.awards.disburse', $award) }}">
        @csrf
        <div class="grid">
            <div><label>{{ __('ui.amount') }}</label>
                <input name="amount" type="number" step="any" min="0.01"
                       value="{{ old('amount', $award->instalmentAmount()) }}">
                @error('amount')<span class="error">{{ $message }}</span>@enderror</div>
            <div><label>{{ __('ui.stipend_period') }}</label>
                <input name="period" value="{{ old('period') }}" placeholder="Q1 2026"></div>
            <div><label>{{ __('ui.date') }} *</label>
                <input name="paid_on" type="date" value="{{ old('paid_on', now()->toDateString()) }}" required>
                @error('paid_on')<span class="error">{{ $message }}</span>@enderror</div>
            <div><label>{{ __('ui.method') }} *</label>
                <input name="method" value="{{ old('method', 'cash') }}" required></div>
            <div><label>{{ __('ui.reference') }}</label>
                <input name="reference" value="{{ old('reference') }}"></div>
        </div>
        <div style="margin-top:1rem"><button class="btn">{{ __('ui.stipend_disburse') }}</button></div>
    </form>
</div>
@endif
@endcan

<div class="card">
    <h3 style="margin-top:0">{{ __('ui.stipend_report') }}</h3>
    @if($award->disbursements->isEmpty())<div class="empty">{{ __('ui.no_records') }}</div>@else
    <div class="overflow-x-auto">
    <table>
        <thead><tr>
            <th>{{ __('ui.date') }}</th><th>{{ __('ui.stipend_period') }}</th><th>{{ __('ui.amount') }}</th>
            <th>{{ __('ui.method') }}</th><th>{{ __('ui.reference') }}</th><th>{{ __('ui.by') }}</th>
        </tr></thead>
        <tbody>
        @foreach($award->disbursements->sortByDesc('paid_on') as $d)
            <tr>
                <td>{{ $d->paid_on?->format('d M Y') }}</td>
                <td>{{ $d->period ?? '—' }}</td>
                <td><strong>{{ number_format((float) $d->amount, 2) }}</strong></td>
                <td>{{ $d->method }}</td>
                <td>{{ $d->reference ?? '—' }}</td>
                <td>{{ $d->payer?->name ?? '—' }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
    @endif
</div>
@endsection
