@extends('academiccore::print.layout', ['title' => __('p10.history_sheet')])

@php
    $types = \Modules\AcademicCore\Services\StudentTimelineService::typeOptions();
    $guardian = $student->guardian;
    $applied = array_filter([
        is_string($filters['type'] ?? null) && isset($types[$filters['type']]) ? __('p10.filter_type').': '.$types[$filters['type']] : null,
        is_numeric($filters['year'] ?? null) && isset($yearOptions[(int) $filters['year']]) ? __('p10.filter_year').': '.$yearOptions[(int) $filters['year']] : null,
        is_string($filters['from'] ?? null) && $filters['from'] !== '' ? __('p10.filter_from').': '.$filters['from'] : null,
        is_string($filters['to'] ?? null) && $filters['to'] !== '' ? __('p10.filter_to').': '.$filters['to'] : null,
    ]);
@endphp

@section('print-styles')
    .who{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:4px 18px;font-size:.88rem;margin-bottom:12px}
    .who b{color:#475569}
    table.grid td.when{white-space:nowrap;width:1%}
    table.grid td.kind{white-space:nowrap;color:#475569;font-size:.78rem}
    .ev-title{font-weight:700}
@endsection

@section('subject')
    <div style="margin-top:6px;font-size:1rem;font-weight:700">{{ $student->full_name }}</div>
@endsection

@section('sheet')
    <div class="who">
        <div><b>{{ __('a1.adm_no') }}:</b> {{ $student->admission_no ?: '—' }}@if($student->unique_id) · {{ $student->unique_id }}@endif</div>
        <div><b>{{ __('ui.class') }}:</b> {{ $record?->schoolClass?->name ?? '—' }}@if($record?->section) · {{ $record->section->name }}@endif · {{ __('ui.roll') }} {{ $record?->roll_no ?? '—' }}</div>
        <div><b>{{ __('a1.date_of_birth') }}:</b> {{ $student->date_of_birth?->translatedFormat('d M Y') ?? '—' }}</div>
        <div><b>{{ __('a1.admission_date') }}:</b> {{ $student->admission_date?->translatedFormat('d M Y') ?? '—' }}</div>
        <div><b>{{ __('ui.guardian') }}:</b> {{ $guardian?->guardian_name ?: ($guardian?->father_name ?: '—') }}</div>
        <div><b>{{ __('ui.status') }}:</b> {{ $student->is_active ? __('ui.active') : __('ui.inactive') }}</div>
    </div>

    @if($applied || $capped)
        <div class="notes">
            @if($applied)<div>{{ implode(' · ', $applied) }}</div>@endif
            @if($capped)<div>{{ __('p10.print_capped', ['cap' => count($events), 'total' => $total]) }}</div>@endif
        </div>
    @endif

    <table class="grid">
        <thead><tr><th>{{ __('ui.date') }}</th><th>{{ __('p10.col_type') }}</th><th>{{ __('p10.col_event') }}</th></tr></thead>
        <tbody>
        @forelse($events as $e)
            <tr>
                <td class="when">{{ $e['at']->translatedFormat('d M Y') }}</td>
                <td class="kind">{{ $types[$e['type']] ?? $e['type'] }}@if($e['year_label'])<br>{{ $e['year_label'] }}@endif</td>
                <td><div class="ev-title">{{ $e['title'] }}</div>@if($e['detail'])<div class="muted">{{ $e['detail'] }}</div>@endif</td>
            </tr>
        @empty
            <tr><td colspan="3" class="muted">{{ __('p10.timeline_empty') }}</td></tr>
        @endforelse
        </tbody>
    </table>
    <p class="muted" style="font-size:.78rem;margin-top:10px">{{ __('p10.history_footer', ['count' => $events->count()]) }}</p>
@endsection
