@extends('documents::print.layout', ['title' => __('ui.progress_report').' — '.$student->full_name])

@section('print-styles')
    .report-card{background:#fff;max-width:800px;margin:24px auto;padding:34px 40px;box-shadow:0 14px 36px -18px rgba(2,6,23,.35);border:1px solid #e5e7eb;position:relative}
    .report-card .top{text-align:center;border-bottom:3px double #4f46e5;padding-bottom:12px;margin-bottom:16px}
    .report-card .top h2{margin:0;font-size:1.4rem;color:#1e293b}
    .report-card .top .sub{color:#475569;font-size:.95rem;margin-top:4px;font-weight:600}
    .report-card .top .meta{color:#64748b;font-size:.85rem;margin-top:2px}
    .report-card .studentbar{display:flex;align-items:center;gap:16px;margin-bottom:18px;padding:12px 14px;background:#f8fafc;border-radius:10px;border:1px solid #e5e7eb}
    .report-card .studentbar img,.report-card .studentbar .noimg{width:70px;height:70px;border-radius:8px;object-fit:cover;background:#e2e8f0;display:flex;align-items:center;justify-content:center;color:#94a3b8;font-size:1.6rem;font-weight:700;flex-shrink:0}
    .report-card .studentbar .info{flex:1;display:grid;grid-template-columns:repeat(2,1fr);gap:2px 20px;font-size:.88rem}
    .report-card .studentbar .info b{color:#1e293b}
    .report-card table.marks{width:100%;border-collapse:collapse;margin-bottom:16px}
    .report-card table.marks th,.report-card table.marks td{border:1px solid #cbd5e1;padding:.5rem .6rem;font-size:.88rem;text-align:center}
    .report-card table.marks th{background:#f1f5f9;font-weight:700;color:#334155}
    .report-card table.marks td:first-child,.report-card table.marks th:first-child{text-align:left}
    .report-card table.marks tr.fail td{color:#b91c1c}
    .report-card .summary{display:grid;grid-template-columns:repeat(4,1fr);gap:10px;margin-bottom:18px}
    .report-card .summary .box{background:#f8fafc;border:1px solid #e5e7eb;border-radius:8px;padding:10px;text-align:center}
    .report-card .summary .box .n{font-size:1.3rem;font-weight:800;color:#4f46e5}
    .report-card .summary .box .l{font-size:.72rem;color:#64748b;text-transform:uppercase;letter-spacing:.04em}
    .report-card .result-banner{text-align:center;padding:.6rem;border-radius:8px;font-weight:700;margin-bottom:20px}
    .report-card .result-banner.pass{background:#dcfce7;color:#166534}
    .report-card .result-banner.fail{background:#fee2e2;color:#991b1b}
    .report-card .signs{display:flex;justify-content:space-between;gap:40px;margin-top:50px;padding:0 10px}
    .report-card .sign{flex:1;text-align:center;border-top:1.5px solid #475569;padding-top:6px;font-size:.85rem;color:#475569;font-weight:600}
    @media print{ .report-card{box-shadow:none;margin:0;width:auto} }
@endsection

@section('documents')
@php
    $schoolName = \Modules\Builder\Models\SiteSetting::current()->site_name;
    $photoUrl = \Modules\Documents\Services\DocumentService::media($student->photo);
    $result = $report['result'];
    // Placement comes from the result row (where this exam was sat), not the
    // student's current enrollment: after promotion the old enrollment is no
    // longer "live", which used to leave this page with a null record.
    $className   = optional($result->schoolClass)->name;
    $sectionName = optional($result->section)->name;
@endphp
<div class="report-card">
    <div class="top">
        <h2>{{ $schoolName }}</h2>
        <div class="sub">{{ __('ui.progress_report') }}</div>
        <div class="meta">{{ $exam->name }} @if($className) — {{ $className }} @endif @if($sectionName) ({{ $sectionName }}) @endif</div>
    </div>

    <div class="studentbar">
        @if($photoUrl)
            <img src="{{ $photoUrl }}" alt="">
        @else
            <div class="noimg">{{ strtoupper(substr($student->full_name, 0, 1)) }}</div>
        @endif
        <div class="info">
            <div>{{ __('ui.name') }}: <b>{{ $student->full_name }}</b></div>
            <div>{{ __('ui.admission_no') }}: <b>{{ $student->admission_no }}</b></div>
            <div>{{ __('ui.roll') }}: <b>{{ optional($record)->roll_no ?? '—' }}</b></div>
            <div>{{ __('ui.class') }}: <b>{{ $className ?? '—' }} @if($sectionName) — {{ $sectionName }} @endif</b></div>
        </div>
    </div>

    <table class="marks">
        <thead>
            <tr>
                <th>{{ __('ui.subject') }}</th>
                <th>{{ __('ui.full_mark') }}</th>
                <th>{{ __('ui.pass_mark') }}</th>
                <th>{{ __('ui.marks_obtained') }}</th>
                <th>{{ __('ui.grade') }}</th>
                <th>{{ __('ui.gpa') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach($report['subjects'] as $row)
                <tr class="{{ $row['absent'] || ($row['obtained'] !== null && $row['obtained'] < $row['pass_mark']) ? 'fail' : '' }}">
                    <td>
                        {{ optional($row['subject'])->name ?? '—' }}
                        @if(($row['has_practical'] ?? false) && ! $row['absent'])
                            <small style="color:#64748b">({{ __('ui.theory') }} {{ (int) $row['theory'] }} + {{ __('ui.practical') }} {{ (int) ($row['practical'] ?? 0) }})</small>
                        @endif
                    </td>
                    <td>{{ (int) $row['full_mark'] }}</td>
                    <td>{{ (int) $row['pass_mark'] }}</td>
                    <td>{{ $row['absent'] ? __('ui.absent') : (int) $row['obtained'] }}</td>
                    <td>{{ $row['grade'] ?? '—' }}</td>
                    <td>{{ number_format($row['gpa'], 2) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="summary">
        <div class="box"><div class="n">{{ (int) $result->total_marks }}/{{ (int) $result->total_full_mark }}</div><div class="l">{{ __('ui.total_marks') }}</div></div>
        <div class="box"><div class="n">{{ number_format($result->gpa, 2) }}</div><div class="l">{{ __('ui.gpa') }}</div></div>
        <div class="box"><div class="n">{{ $result->grade ?? '—' }}</div><div class="l">{{ __('ui.grade') }}</div></div>
        <div class="box"><div class="n">{{ $result->position }}/{{ $report['classSize'] }}</div><div class="l">{{ __('ui.position') }}</div></div>
    </div>

    <div class="result-banner {{ $result->is_pass ? 'pass' : 'fail' }}">
        {{ $result->is_pass ? __('ui.pass') : __('ui.fail') }}
    </div>

    <div class="signs">
        <div class="sign">{{ __('ui.class_teacher') }}</div>
        <div class="sign">{{ __('ui.guardian') }}</div>
        <div class="sign">{{ __('ui.principal') }}</div>
    </div>
</div>
@endsection
