@extends('layouts.admin')
@section('title', 'Summary')

@section('content')
<div class="page-head"><h1>{{ __('ui.summary') }}</h1></div>

{{-- Session picker — filters by academic_year_id, not by date, so money that
     belongs to a session still counts as that session's even when it is
     collected outside its calendar span. Leaving the dates blank shows the
     whole session; filling them narrows within it. --}}
<div class="card">
    <form method="GET" action="{{ route('accounting.summary') }}">
        <div class="grid">
            <div><label>Academic Year</label>
                <select name="academic_year_id" style="width:100%">
                    @foreach($years as $ay)
                        <option value="{{ $ay->id }}" {{ $yearId == $ay->id ? 'selected' : '' }}>
                            {{ $ay->title }}{{ $ay->is_active ? ' — ' . __('ui.active') : '' }}
                        </option>
                    @endforeach
                    <option value="all" {{ $yearId === null ? 'selected' : '' }}>{{ __('ui.all') }}</option>
                </select>
            </div>
            <div><label>Date ({{ __('ui.from_account') }})</label>
                <input name="from" type="date" value="{{ $from }}"></div>
            <div><label>Date ({{ __('ui.to_account') }})</label>
                <input name="to" type="date" value="{{ $to }}"></div>
            <div style="align-self:end">
                <button class="btn btn-sm" type="submit">{{ __('ui.generate') }}</button>
            </div>
        </div>
    </form>
    <p style="color:var(--muted);font-size:.8rem;margin:.6rem 0 0">
        @if($year)
            Showing <strong>{{ $year->title }}</strong>{{ $from && $to ? ', narrowed to the dates above' : ' (whole session)' }}.
        @else
            Showing <strong>every session</strong>{{ $from && $to ? ', narrowed to the dates above' : '' }}.
        @endif
        Choosing a session here does not change the school's system-wide active academic year.
    </p>
</div>

<div class="grid">
    <div class="card">
        <label>{{ __('ui.total_income') }}</label>
        <h1>{{ number_format($data['income'], 2) }}</h1>
    </div>
    <div class="card">
        <label>{{ __('ui.total_expense') }}</label>
        <h1>{{ number_format($data['expense'], 2) }}</h1>
    </div>
    <div class="card">
        <label>{{ __('ui.net_balance') }}</label>
        <h1><span class="badge">{{ number_format($data['net'], 2) }}</span></h1>
    </div>
</div>

<div class="grid">
    <div class="card">
        <div class="page-head"><h1>{{ __('ui.income') }} — {{ __('ui.head') }}</h1></div>
        @if(empty($data['income_by_head']))<div class="empty">{{ __('ui.no_records') }}</div>@else
        <div class="overflow-x-auto">
        <table>
            <thead><tr><th>{{ __('ui.head') }}</th><th>{{ __('ui.amount') }}</th></tr></thead>
            <tbody>
            @foreach($data['income_by_head'] as $headName => $amount)
                <tr>
                    <td>{{ $headName }}</td>
                    <td>{{ number_format($amount, 2) }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
        </div>
        @endif
    </div>
    <div class="card">
        <div class="page-head"><h1>{{ __('ui.expense') }} — {{ __('ui.head') }}</h1></div>
        @if(empty($data['expense_by_head']))<div class="empty">{{ __('ui.no_records') }}</div>@else
        <div class="overflow-x-auto">
        <table>
            <thead><tr><th>{{ __('ui.head') }}</th><th>{{ __('ui.amount') }}</th></tr></thead>
            <tbody>
            @foreach($data['expense_by_head'] as $headName => $amount)
                <tr>
                    <td>{{ $headName }}</td>
                    <td>{{ number_format($amount, 2) }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
        </div>
        @endif
    </div>
</div>
@endsection
