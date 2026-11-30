@extends('layouts.admin')
@section('title', __('ui.board_candidates'))

@section('content')
<div class="page-head"><h1>{{ __('ui.board_candidates') }}</h1>
    <div style="display:flex;gap:.5rem;flex-wrap:wrap">
        <a href="{{ route('settings.board') }}" class="btn btn-ghost">{{ __('ui.board_settings') }}</a>
        @foreach(['csv' => 'CSV', 'excel' => 'Excel', 'pdf' => 'PDF'] as $fmt => $label)
            <a class="btn btn-sm btn-ghost"
               href="{{ route('exam.board.export', ['format' => $fmt, 'exam_type' => $examType, 'exam_year' => $examYear, 'class_id' => $classId]) }}">{{ $label }}</a>
        @endforeach
    </div>
</div>

@if($errors->any())
    <div class="card" style="border-color:#dc2626;color:#b91c1c;margin-bottom:1rem">{{ $errors->first() }}</div>
@endif

{{-- The school's board identity; blank here means blank on every transcript. --}}
<div class="card" style="margin-bottom:1rem">
    <div class="grid">
        <div><small>{{ __('ui.eiin') }}</small><br><strong>{{ $school['eiin'] ?: '—' }}</strong></div>
        <div><small>{{ __('ui.board') }}</small><br><strong>{{ $school['board'] ? __('ui.board_'.$school['board']) : '—' }}</strong></div>
        <div><small>{{ __('ui.school_code') }}</small><br><strong>{{ $school['school_code'] ?: '—' }}</strong></div>
        <div><small>{{ __('ui.centre_code') }}</small><br><strong>{{ $school['centre_code'] ?: '—' }}</strong></div>
    </div>
</div>

@can('examination.marks.enter')
<div class="card" style="margin-bottom:1rem">
    <h3 style="margin-top:0">{{ __('ui.board_register_class') }}</h3>
    <form method="POST" action="{{ route('exam.board.registerClass') }}">
        @csrf
        <div class="grid">
            <div><label>{{ __('ui.exam_type') }} *</label>
                <select name="exam_type" required>
                    @foreach($examTypes as $t)<option value="{{ $t }}" {{ $examType === $t ? 'selected' : '' }}>{{ $t }}</option>@endforeach
                </select></div>
            <div><label>{{ __('ui.exam_year') }} *</label>
                <input name="exam_year" type="number" min="2000" max="{{ (int) date('Y') + 2 }}" value="{{ $examYear }}" required></div>
            <div><label>{{ __('ui.class') }} *</label>
                <select name="class_id" required>
                    <option value="">—</option>
                    @foreach($classes as $c)<option value="{{ $c->id }}" {{ (int) $classId === $c->id ? 'selected' : '' }}>{{ $c->name }}</option>@endforeach
                </select></div>
            <div><label>{{ __('ui.section') }}</label>
                <select name="section_id">
                    <option value="">{{ __('ui.all') }}</option>
                    @foreach($sections as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach
                </select></div>
            <div><label>{{ __('ui.board_group') }}</label><input name="group_name" placeholder="Science"></div>
            <div><label>{{ __('ui.board_session') }}</label><input name="session" placeholder="2024-25"></div>
        </div>
        <div style="margin-top:1rem"><button class="btn">{{ __('ui.board_register_class') }}</button></div>
    </form>
</div>
@endcan

{{-- Which sitting to view --}}
<div class="card" style="margin-bottom:1rem">
    <form method="GET" action="{{ route('exam.board.index') }}">
        <div class="grid">
            <div><label>{{ __('ui.exam_type') }}</label>
                <select name="exam_type" onchange="this.form.submit()">
                    @foreach($examTypes as $t)<option value="{{ $t }}" {{ $examType === $t ? 'selected' : '' }}>{{ $t }}</option>@endforeach
                </select></div>
            <div><label>{{ __('ui.exam_year') }}</label>
                <input name="exam_year" type="number" value="{{ $examYear }}" onchange="this.form.submit()"></div>
            <div><label>{{ __('ui.class') }}</label>
                <select name="class_id" onchange="this.form.submit()">
                    <option value="">{{ __('ui.all') }}</option>
                    @foreach($classes as $c)<option value="{{ $c->id }}" {{ $classId === $c->id ? 'selected' : '' }}>{{ $c->name }}</option>@endforeach
                </select></div>
        </div>
    </form>
    @if($sittings->isNotEmpty())
        <div style="margin-top:.75rem;color:#64748b;font-size:.85rem">
            {{ __('ui.board_sitting') }}:
            @foreach($sittings as $s)
                <a href="{{ route('exam.board.index', ['exam_type' => $s->exam_type, 'exam_year' => $s->exam_year]) }}">{{ $s->exam_type }} {{ $s->exam_year }} ({{ $s->total }})</a>@if(! $loop->last) · @endif
            @endforeach
        </div>
    @endif
</div>

<div class="card">
    @if($candidates->isEmpty())<div class="empty">{{ __('ui.board_no_candidates') }}</div>@else
    <div class="overflow-x-auto">
    <table>
        <thead><tr>
            <th>{{ __('ui.student') }}</th><th>{{ __('ui.board_registration_no') }}</th><th>{{ __('ui.board_roll') }}</th>
            <th>{{ __('ui.board_group') }}</th><th>{{ __('ui.board_session') }}</th><th>{{ __('ui.status') }}</th><th></th>
        </tr></thead>
        <tbody>
        @foreach($candidates as $r)
            <tr>
                <td><strong>{{ $r->student?->full_name ?? '—' }}</strong><br>
                    <small>{{ __('ui.admission_no') }}: {{ $r->student?->admission_no ?? '—' }}</small></td>
                @can('examination.marks.enter')
                <td colspan="5">
                    <form method="POST" action="{{ route('exam.board.update', $r) }}" style="display:flex;gap:.4rem;flex-wrap:wrap;align-items:center">
                        @csrf @method('PUT')
                        <input name="registration_no" value="{{ $r->registration_no }}" placeholder="{{ __('ui.board_registration_no') }}" style="max-width:150px">
                        <input name="board_roll" value="{{ $r->board_roll }}" placeholder="{{ __('ui.board_roll') }}" style="max-width:120px">
                        <input name="group_name" value="{{ $r->group_name }}" placeholder="{{ __('ui.board_group') }}" style="max-width:120px">
                        <input name="session" value="{{ $r->session }}" placeholder="{{ __('ui.board_session') }}" style="max-width:110px">
                        <select name="status" style="max-width:130px">
                            @foreach($statuses as $st)<option value="{{ $st }}" {{ $r->status === $st ? 'selected' : '' }}>{{ $st }}</option>@endforeach
                        </select>
                        <button class="btn btn-sm">{{ __('ui.update') }}</button>
                    </form>
                </td>
                @else
                <td>{{ $r->registration_no ?? '—' }}</td>
                <td>{{ $r->board_roll ?? '—' }}</td>
                <td>{{ $r->group_name ?? '—' }}</td>
                <td>{{ $r->session ?? '—' }}</td>
                <td><span class="badge">{{ $r->status }}</span></td>
                @endcan
                <td class="actions">
                    <a href="{{ route('exam.board.transcript', $r->student_id) }}" class="btn btn-sm btn-ghost" target="_blank">{{ __('ui.transcript') }}</a>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
    @endif
</div>
@endsection
