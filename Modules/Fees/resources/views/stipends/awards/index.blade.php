@extends('layouts.admin')
@section('title', __('ui.stipend_awards'))

@section('content')
<div class="page-head"><h1>{{ __('ui.stipend_awards') }}</h1>
    <div style="display:flex;gap:.5rem;flex-wrap:wrap">
        <a href="{{ route('fees.stipends.programs.index') }}" class="btn btn-ghost">{{ __('ui.stipend_programs') }}</a>
        <a href="{{ route('fees.stipends.report') }}" class="btn btn-ghost">{{ __('ui.stipend_report') }}</a>
    </div>
</div>

@if($errors->any())
    <div class="card" style="border-color:#dc2626;color:#b91c1c;margin-bottom:1rem">{{ $errors->first() }}</div>
@endif

@if($programs->isEmpty())
    <div class="card"><div class="empty">
        {{ __('ui.no_records') }} —
        <a href="{{ route('fees.stipends.programs.create') }}">{{ __('ui.stipend_programs') }}</a>
    </div></div>
@else

{{-- Award a whole class at once: how a government stipend list is actually enrolled. --}}
@can('stipends.manage')
<div class="card" style="margin-bottom:1rem">
    <h3 style="margin-top:0">{{ __('ui.stipend_award_class') }}</h3>
    <form method="POST" action="{{ route('fees.stipends.awards.class') }}">
        @csrf
        <div class="grid">
            <div><label>{{ __('ui.stipend_programs') }} *</label>
                <select name="stipend_program_id" required>
                    @foreach($programs as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach
                </select></div>
            <div><label>{{ __('ui.class') }}</label>
                <select name="class_id">
                    <option value="">{{ __('ui.all') }}</option>
                    @foreach($classes as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach
                </select></div>
            <div><label>{{ __('ui.section') }}</label>
                <select name="section_id">
                    <option value="">{{ __('ui.all') }}</option>
                    @foreach($sections as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach
                </select></div>
        </div>
        <div style="margin-top:1rem"><button class="btn">{{ __('ui.stipend_award_class') }}</button></div>
    </form>
</div>
@endcan

{{-- Filters --}}
<div class="card" style="margin-bottom:1rem">
    <form method="GET" action="{{ route('fees.stipends.awards.index') }}">
        <div class="grid">
            <div><label>{{ __('ui.stipend_programs') }}</label>
                <select name="program_id" onchange="this.form.submit()">
                    <option value="">{{ __('ui.all') }}</option>
                    @foreach($programs as $p)
                        <option value="{{ $p->id }}" {{ $programId === $p->id ? 'selected' : '' }}>{{ $p->name }}</option>
                    @endforeach
                </select></div>
            <div><label>{{ __('ui.class') }}</label>
                <select name="class_id" onchange="this.form.submit()">
                    <option value="">{{ __('ui.all') }}</option>
                    @foreach($classes as $c)
                        <option value="{{ $c->id }}" {{ $classId === $c->id ? 'selected' : '' }}>{{ $c->name }}</option>
                    @endforeach
                </select></div>
        </div>
    </form>
</div>

<div class="card">
    @if($awards->isEmpty())<div class="empty">{{ __('ui.stipend_no_awards') }}</div>@else
    <div class="overflow-x-auto">
    <table>
        <thead><tr>
            <th>{{ __('ui.student') }}</th><th>{{ __('ui.stipend_programs') }}</th>
            <th>{{ __('ui.stipend_instalment') }}</th><th>{{ __('ui.stipend_paid_total') }}</th>
            <th>{{ __('ui.stipend_payee') }}</th><th>{{ __('ui.status') }}</th><th></th>
        </tr></thead>
        <tbody>
        @foreach($awards as $a)
            <tr>
                <td><strong>{{ $a->student?->full_name ?? '—' }}</strong><br>
                    <small>{{ __('ui.admission_no') }}: {{ $a->student?->admission_no ?? '—' }}</small></td>
                <td>{{ $a->program?->name ?? '—' }}<br>
                    <small><span class="badge">{{ $a->program ? __('ui.stipend_source_'.$a->program->source) : '—' }}</span></small></td>
                <td>{{ number_format($a->instalmentAmount(), 2) }}</td>
                <td><strong>{{ number_format($a->paidTotal(), 2) }}</strong><br>
                    <small>{{ $a->disbursements->count() }}×</small></td>
                <td>{{ $a->payee_name ?? '—' }}@if($a->payee_account)<br><small>{{ $a->payee_method }} {{ $a->payee_account }}</small>@endif</td>
                <td>
                    @if($a->status === 'active')<span class="badge badge-success">{{ __('ui.active') }}</span>
                    @else<span class="badge">{{ $a->status }}</span>@endif
                </td>
                <td class="actions">
                    <a href="{{ route('fees.stipends.awards.show', $a) }}" class="btn btn-sm btn-ghost">{{ __('ui.view') }}</a>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
    {{ $awards->links() }}
    @endif
</div>
@endif
@endsection
