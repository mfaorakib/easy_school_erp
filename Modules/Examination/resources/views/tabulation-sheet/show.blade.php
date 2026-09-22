@extends('documents::print.layout', ['title' => __('ui.tabulation_sheet').' — '.$exam->name])

@section('print-styles')
    @page{size:A4 landscape;margin:14px}
    .tabsheet{background:#fff;margin:12px auto;padding:20px 26px;box-shadow:0 14px 36px -18px rgba(2,6,23,.35);border:1px solid #e5e7eb}
    .tabsheet .top{text-align:center;border-bottom:3px double #4f46e5;padding-bottom:10px;margin-bottom:14px}
    .tabsheet .top h2{margin:0;font-size:1.3rem;color:#1e293b}
    .tabsheet .top .sub{color:#475569;font-size:.9rem;margin-top:2px;font-weight:600}
    .tabsheet table{width:100%;border-collapse:collapse;font-size:.76rem}
    .tabsheet th,.tabsheet td{border:1px solid #cbd5e1;padding:.3rem .4rem;text-align:center;white-space:nowrap}
    .tabsheet th{background:#f1f5f9;font-weight:700;color:#334155}
    .tabsheet td.name{text-align:left;white-space:normal;min-width:130px}
    .tabsheet tr.fail td.result-cell{color:#b91c1c;font-weight:700}
    .tabsheet tr td.result-cell{font-weight:700;color:#166534}
    .tabsheet tr.absent-cell{color:#b91c1c}
    @media print{ .tabsheet{box-shadow:none;margin:0} }
@endsection

@section('documents')
@php($schoolName = \Modules\Builder\Models\SiteSetting::current()->site_name)
<div class="tabsheet">
    <div class="top">
        <h2>{{ $schoolName }}</h2>
        <div class="sub">{{ __('ui.tabulation_sheet') }} — {{ $exam->name }} — {{ optional($schoolClass)->name }} @if(optional($section)->name) ({{ $section->name }}) @endif</div>
    </div>

    <table>
        <thead>
            <tr>
                <th>{{ __('ui.roll') }}</th>
                <th>{{ __('ui.name') }}</th>
                @foreach($sheet['subjects'] as $schedule)
                    {{-- Combined full mark: the cells below carry theory + practical, so the header has to be measured the same way. --}}
                    <th>{{ optional($schedule->subject)->name ?? '—' }}<br><small>({{ (int) $schedule->combinedFullMark() }})</small></th>
                @endforeach
                <th>{{ __('ui.total_marks') }}</th>
                <th>{{ __('ui.gpa') }}</th>
                <th>{{ __('ui.grade') }}</th>
                <th>{{ __('ui.position') }}</th>
                <th>{{ __('ui.result') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse($sheet['rows'] as $row)
                <tr>
                    <td>{{ $row['roll_no'] ?? '—' }}</td>
                    <td class="name">{{ $row['student']->full_name }}</td>
                    @foreach($sheet['subjects'] as $schedule)
                        @php($cell = $row['marks'][$schedule->subject_id] ?? ['obtained' => null, 'absent' => true])
                        <td class="{{ $cell['absent'] ? 'absent-cell' : '' }}">
                            {{ $cell['absent'] ? __('ui.absent') : (int) $cell['obtained'] }}
                        </td>
                    @endforeach
                    <td>{{ $row['result'] ? (int) $row['result']->total_marks.'/'.(int) $row['result']->total_full_mark : '—' }}</td>
                    <td>{{ $row['result'] ? number_format($row['result']->gpa, 2) : '—' }}</td>
                    <td>{{ optional($row['result'])->grade ?? '—' }}</td>
                    <td>{{ optional($row['result'])->position ?? '—' }}</td>
                    <td class="result-cell {{ $row['result'] && ! $row['result']->is_pass ? 'fail' : '' }}">
                        {{ $row['result'] ? ($row['result']->is_pass ? __('ui.pass') : __('ui.fail')) : '—' }}
                    </td>
                </tr>
            @empty
                <tr><td colspan="{{ count($sheet['subjects']) + 6 }}">{{ __('ui.no_records') }}</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
