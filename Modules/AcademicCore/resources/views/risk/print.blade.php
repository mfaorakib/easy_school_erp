@extends('academiccore::print.layout', ['title' => __('p10.at_risk_title')])

@php
    $applied = array_filter([
        $filters['class_id'] ? __('ui.class').': '.($classes[$filters['class_id']] ?? $filters['class_id']) : null,
        $filters['section_id'] ? __('ui.section').': '.($sections[$filters['section_id']] ?? $filters['section_id']) : null,
        $filters['flag'] ? __('p10.col_flags').': '.__('p10.flag_'.$filters['flag']) : null,
        $filters['severity'] ? __('p10.col_severity').': '.__('p10.severity_'.$filters['severity']) : null,
        $filters['q'] !== '' ? __('kit.search').': '.$filters['q'] : null,
    ]);
@endphp

@section('print-styles')
    table.grid td.sl{width:1%;white-space:nowrap}
    .fl{margin:0;padding:0;list-style:none}
    .fl li{margin:0 0 2px}
@endsection

@section('subject')
    <div style="margin-top:6px;font-size:.9rem">{{ __('p10.at_risk_subtitle', ['n' => number_format($counts['students'])]) }}</div>
@endsection

@section('sheet')
    @if($applied || $capped || $feesHidden)
        <div class="notes">
            @if($applied)<div>{{ implode(' · ', $applied) }}</div>@endif
            @if($capped)<div>{{ __('p10.print_capped', ['cap' => count($rows), 'total' => $total]) }}</div>@endif
            @if($feesHidden)<div>{{ __('p10.fees_hidden_note') }}</div>@endif
        </div>
    @endif

    <table class="grid">
        <thead>
            <tr>
                <th>#</th><th>{{ __('a1.adm_no') }}</th><th>{{ __('ui.student') }}</th><th>{{ __('ui.class') }}</th>
                <th>{{ __('p10.col_severity') }}</th><th>{{ __('p10.col_flags') }}</th>
            </tr>
        </thead>
        <tbody>
        @forelse($rows as $i => $row)
            @php
                $student = $students->get($row['id']);
                $record = $student?->liveRecord->first();
            @endphp
            <tr>
                <td class="sl">{{ $i + 1 }}</td>
                <td>{{ $student?->admission_no ?: '—' }}</td>
                <td><b>{{ $row['name'] }}</b></td>
                <td>{{ $record?->schoolClass?->name ?? '—' }}@if($record?->section) · {{ $record->section->name }}@endif<br><span class="muted">{{ __('ui.roll') }} {{ $record?->roll_no ?? '—' }}</span></td>
                <td><span class="pill {{ $row['top'] }}">{{ __('p10.severity_'.$row['top']) }}</span></td>
                <td>
                    <ul class="fl">
                        @foreach($row['flags'] as $flag)
                            <li><span class="pill {{ $flag['severity'] }}">{{ $flag['label'] }}</span> <span class="muted">{{ $flag['detail'] }}</span></li>
                        @endforeach
                    </ul>
                </td>
            </tr>
        @empty
            <tr><td colspan="6" class="muted">{{ __('p10.none_at_risk') }}</td></tr>
        @endforelse
        </tbody>
    </table>
@endsection
