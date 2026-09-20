@extends('layouts.admin')
@section('title', __('ui.stipend_report'))

@section('content')
<div class="page-head"><h1>{{ __('ui.stipend_report') }}</h1>
    <div style="display:flex;gap:.5rem;flex-wrap:wrap">
        <a href="{{ route('fees.stipends.awards.index') }}" class="btn btn-ghost">{{ __('ui.stipend_awards') }}</a>
        @foreach(['csv' => 'CSV', 'excel' => 'Excel', 'pdf' => 'PDF'] as $fmt => $label)
            <a class="btn btn-sm btn-ghost"
               href="{{ route('fees.stipends.report.export', array_merge(['format' => $fmt], array_filter($filters))) }}">{{ $label }}</a>
        @endforeach
    </div>
</div>

<div class="card" style="margin-bottom:1rem">
    <form method="GET" action="{{ route('fees.stipends.report') }}">
        <div class="grid">
            <div><label>{{ __('ui.stipend_programs') }}</label>
                <select name="program_id">
                    <option value="">{{ __('ui.all') }}</option>
                    @foreach($programs as $p)
                        <option value="{{ $p->id }}" {{ (int) ($filters['program_id'] ?? 0) === $p->id ? 'selected' : '' }}>{{ $p->name }}</option>
                    @endforeach
                </select></div>
            <div><label>{{ __('ui.stipend_source') }}</label>
                <select name="source">
                    <option value="">{{ __('ui.all') }}</option>
                    @foreach($sources as $src)
                        <option value="{{ $src }}" {{ ($filters['source'] ?? '') === $src ? 'selected' : '' }}>{{ __('ui.stipend_source_'.$src) }}</option>
                    @endforeach
                </select></div>
            <div><label>{{ __('ui.from') }}</label><input type="date" name="from" value="{{ $filters['from'] }}"></div>
            <div><label>{{ __('ui.to') }}</label><input type="date" name="to" value="{{ $filters['to'] }}"></div>
        </div>
        <div style="margin-top:1rem"><button class="btn btn-sm">{{ __('ui.filter') }}</button></div>
    </form>
</div>

<div class="card" style="margin-bottom:1rem">
    <div class="grid">
        <div><small>{{ __('ui.total') }}</small><br><strong style="font-size:1.35rem">{{ number_format($total, 2) }}</strong></div>
        <div><small>{{ __('ui.students') }}</small><br><strong style="font-size:1.35rem">{{ $students }}</strong></div>
        <div><small>{{ __('ui.stipend_report') }}</small><br><strong style="font-size:1.35rem">{{ $rows->count() }}</strong></div>
    </div>
</div>

<div class="card">
    @if($rows->isEmpty())<div class="empty">{{ __('ui.no_records') }}</div>@else
    <div class="overflow-x-auto">
    <table>
        <thead><tr>
            <th>{{ __('ui.date') }}</th><th>{{ __('ui.student') }}</th><th>{{ __('ui.stipend_programs') }}</th>
            <th>{{ __('ui.stipend_source') }}</th><th>{{ __('ui.stipend_period') }}</th>
            <th>{{ __('ui.amount') }}</th><th>{{ __('ui.method') }}</th><th>{{ __('ui.reference') }}</th>
        </tr></thead>
        <tbody>
        @foreach($rows as $d)
            <tr>
                <td>{{ $d->paid_on?->format('d M Y') }}</td>
                <td><strong>{{ $d->award?->student?->full_name ?? '—' }}</strong><br>
                    <small>{{ $d->award?->student?->admission_no ?? '—' }}</small></td>
                <td>{{ $d->award?->program?->name ?? '—' }}</td>
                <td><span class="badge">{{ $d->award?->program ? __('ui.stipend_source_'.$d->award->program->source) : '—' }}</span></td>
                <td>{{ $d->period ?? '—' }}</td>
                <td><strong>{{ number_format((float) $d->amount, 2) }}</strong></td>
                <td>{{ $d->method }}</td>
                <td>{{ $d->reference ?? '—' }}</td>
            </tr>
        @endforeach
        </tbody>
        <tfoot><tr>
            <th colspan="5" style="text-align:end">{{ __('ui.total') }}</th>
            <th>{{ number_format($total, 2) }}</th><th colspan="2"></th>
        </tr></tfoot>
    </table>
    </div>
    @endif
</div>
@endsection
