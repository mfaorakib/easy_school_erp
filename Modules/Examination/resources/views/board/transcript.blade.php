@extends('documents::print.layout', ['title' => __('ui.transcript')])

@section('print-styles')
    .tscript{background:#fff;max-width:820px;margin:24px auto;padding:34px 40px;box-shadow:0 14px 36px -18px rgba(2,6,23,.35);
        border:1px solid #e5e7eb;position:relative}
    .tscript .top{text-align:center;border-bottom:3px double #4f46e5;padding-bottom:12px;margin-bottom:16px}
    .tscript .top h2{margin:0;font-size:1.5rem;color:#1e293b}
    .tscript .top .sub{color:#4f46e5;font-weight:700;margin-top:2px;font-size:.95rem}
    .tscript .top .ident{color:#64748b;font-size:.8rem;margin-top:4px}
    .tscript .info{display:flex;flex-wrap:wrap;gap:.4rem 2rem;font-size:.9rem;margin-bottom:16px}
    .tscript .info div b{color:#475569}
    .tscript table{width:100%;border-collapse:collapse;font-size:.88rem;margin-bottom:8px}
    .tscript th,.tscript td{border:1px solid #cbd5e1;padding:.45rem .6rem;text-align:center}
    .tscript th{background:#eef2ff;color:#3730a3;font-size:.74rem;text-transform:uppercase;letter-spacing:.03em}
    .tscript td.subj{text-align:start;font-weight:600}
    .tscript h3{font-size:1rem;margin:18px 0 6px;color:#1e293b}
    .tscript .gpa{display:flex;gap:1rem;flex-wrap:wrap;margin:10px 0 4px}
    .tscript .gpa .b{flex:1;min-width:110px;background:#f8fafc;border:1px solid #e5e7eb;border-radius:10px;padding:.6rem;text-align:center}
    .tscript .gpa .b b{display:block;font-size:1.2rem;color:#1e293b}
    .tscript .gpa .b small{color:#64748b;font-size:.72rem}
    .tscript .sign{display:flex;justify-content:space-between;margin-top:40px;font-size:.82rem;color:#475569}
    .tscript .sign div{border-top:1px solid #94a3b8;padding-top:6px;min-width:150px;text-align:center}
@endsection

@section('documents')
<div class="tscript">
    <div class="top">
        <h2>{{ $school['school_name'] }}</h2>
        <div class="sub">{{ __('ui.transcript') }}</div>
        <div class="ident">
            @if($school['eiin']){{ __('ui.eiin') }}: {{ $school['eiin'] }}@endif
            @if($school['board']) &middot; {{ __('ui.board') }}: {{ __('ui.board_'.$school['board']) }}@endif
            @if($school['school_code']) &middot; {{ __('ui.school_code') }}: {{ $school['school_code'] }}@endif
        </div>
    </div>

    <div class="info">
        <div><b>{{ __('ui.name') }}:</b> {{ $student?->full_name ?? '—' }}</div>
        <div><b>{{ __('ui.admission_no') }}:</b> {{ $student?->admission_no ?? '—' }}</div>
        @if($registration)
            <div><b>{{ __('ui.board_sitting') }}:</b> {{ $registration->exam_type }} {{ $registration->exam_year }}</div>
            @if($registration->registration_no)<div><b>{{ __('ui.board_registration_no') }}:</b> {{ $registration->registration_no }}</div>@endif
            @if($registration->board_roll)<div><b>{{ __('ui.board_roll') }}:</b> {{ $registration->board_roll }}</div>@endif
            @if($registration->group_name)<div><b>{{ __('ui.board_group') }}:</b> {{ $registration->group_name }}</div>@endif
            @if($registration->session)<div><b>{{ __('ui.board_session') }}:</b> {{ $registration->session }}</div>@endif
        @endif
    </div>

    @forelse($exams as $e)
        <h3>{{ $e['exam'] }}</h3>
        <table>
            <thead><tr>
                <th style="text-align:start">{{ __('ui.subject') }}</th>
                <th>{{ __('ui.marks') }}</th>
            </tr></thead>
            <tbody>
            @foreach($e['subjects'] as $s)
                <tr>
                    <td class="subj">
                        {{ $s['subject'] }}
                        @if(($s['practical'] ?? null) !== null)
                            <small style="color:#64748b">({{ __('ui.theory') }} {{ number_format($s['theory'], 0) }} + {{ __('ui.practical') }} {{ number_format($s['practical'], 0) }})</small>
                        @endif
                    </td>
                    <td>{{ $s['absent'] ? '—' : number_format($s['obtained'], 2) }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
        <div class="gpa">
            <div class="b"><b>{{ number_format($e['total'], 2) }}</b><small>{{ __('ui.total') }} / {{ number_format($e['full'], 2) }}</small></div>
            <div class="b"><b>{{ number_format($e['gpa'], 2) }}</b><small>GPA</small></div>
            <div class="b"><b>{{ $e['grade'] ?? '—' }}</b><small>{{ __('ui.grade') }}</small></div>
            <div class="b"><b>{{ $e['is_pass'] ? __('ui.pass') : __('ui.fail') }}</b><small>{{ __('ui.result') }}</small></div>
        </div>
    @empty
        <div class="empty">{{ __('ui.no_records') }}</div>
    @endforelse

    <div class="sign">
        <div>{{ __('ui.class_teacher') }}</div>
        <div>{{ __('ui.examiner') }}</div>
        <div>{{ __('ui.principal') }}</div>
    </div>
</div>
@endsection
