@extends('documents::print.layout', ['title' => __('ui.exam_routine')])

@section('print-styles')
    @page{size:A4;margin:12mm}
    .rt{background:#fff;margin:24px auto;padding:28px 32px;box-shadow:0 14px 36px -18px rgba(2,6,23,.35);border:1px solid #e5e7eb;max-width:900px}
    .rt .top{text-align:center;border-bottom:3px double #4f46e5;padding-bottom:12px;margin-bottom:18px}
    .rt .top h2{margin:0;font-size:1.45rem;color:#1e293b}
    .rt .top .ex{color:#4f46e5;font-weight:700;margin-top:4px}
    .rt .top .cls{color:#64748b;font-size:.85rem;margin-top:2px}
    .rt table{width:100%;border-collapse:collapse;font-size:.88rem}
    .rt th,.rt td{border:1px solid #cbd5e1;padding:.5rem .6rem;text-align:center}
    .rt th{background:#eef2ff;color:#3730a3;font-size:.72rem;text-transform:uppercase;letter-spacing:.04em}
    .rt td.subj{text-align:start;font-weight:600}
    .rt tr.prac td{background:#f8fafc;color:#475569;font-size:.82rem}
    .rt tr.prac td.subj{padding-inline-start:1.6rem;font-weight:500}
    .rt .sign{display:flex;justify-content:space-between;margin-top:44px;font-size:.82rem;color:#475569}
    .rt .sign div{border-top:1px solid #94a3b8;padding-top:6px;min-width:160px;text-align:center}
    .rt .empty{text-align:center;color:#64748b;padding:2rem}
    @media print{ .rt{box-shadow:none;max-width:none;margin:0;border:0} }
@endsection

@section('documents')
@php $svc = app(\Modules\Printing\Services\PrintService::class); @endphp
<div class="rt">
    <div class="top">
        <h2>{{ $svc->schoolName() }}</h2>
        <div class="ex">
            {{ __('ui.exam_routine') }} — {{ optional($data['exam'])->name }}@if(optional($data['exam'])->type) ({{ $data['exam']->type->name }})@endif
        </div>
        <div class="cls">{{ optional($data['class'])->name }} / {{ optional($data['section'])->name }}</div>
    </div>

    @if($data['schedule']->isEmpty())
        <div class="empty">{{ __('ui.no_records') }}</div>
    @else
        <table>
            <thead>
                <tr>
                    <th style="text-align:start">{{ __('ui.subject') }}</th>
                    <th>{{ __('ui.date') }}</th>
                    <th>{{ __('ui.time') }}</th>
                    <th>{{ __('ui.duration') }}</th>
                    <th>{{ __('ui.room') }}</th>
                    <th>{{ __('ui.full_mark') }}</th>
                </tr>
            </thead>
            <tbody>
            @foreach($data['schedule'] as $row)
                <tr>
                    <td class="subj">{{ $row->subject?->name ?? '—' }}</td>
                    <td>{{ $row->exam_date?->format('d M Y') ?? '—' }}</td>
                    <td>{{ \App\Support\ExamTime::range($row->start_time, $row->end_time) }}</td>
                    <td>{{ \App\Support\ExamTime::duration($row->durationMinutes()) }}</td>
                    <td>{{ $row->room ?: '—' }}</td>
                    <td>{{ (int) $row->combinedFullMark() }}</td>
                </tr>
                @if($row->hasPractical() && $row->practical_date)
                    {{-- The practical usually sits on another day, so it prints as
                         its own line under the theory paper rather than being
                         folded into it. --}}
                    <tr class="prac">
                        <td class="subj">{{ __('ui.practical') }}</td>
                        <td>{{ $row->practical_date->format('d M Y') }}</td>
                        <td>{{ \App\Support\ExamTime::range($row->practical_start_time, $row->practical_end_time) }}</td>
                        <td>{{ \App\Support\ExamTime::duration($row->practicalDurationMinutes()) }}</td>
                        <td>—</td>
                        <td>{{ (int) $row->practical_full_mark }}</td>
                    </tr>
                @endif
            @endforeach
            </tbody>
        </table>
    @endif

    <div class="sign">
        <div>{{ __('ui.class_teacher') }}</div>
        <div>{{ __('ui.principal') }}</div>
    </div>
</div>
@endsection
