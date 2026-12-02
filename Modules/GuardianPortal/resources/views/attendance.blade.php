@extends('guardianportal::layouts.portal')

@section('title', __('ui.attendance_history'))

@section('content')
    @use('Modules\GuardianPortal\Support\PortalFormat', 'F')
    @php
        $pct = (float) $history['percent'];
        $tone = $history['total'] === 0 ? 'primary' : ($pct >= 90 ? 'success' : ($pct >= 75 ? 'warning' : 'danger'));
    @endphp

    <x-gp::page-header :title="__('ui.attendance_history')" :subtitle="$student->full_name"
                       :back="route('portal.children.show', $student->id)" :back-label="$student->full_name"/>

    <div class="grid-stats">
        <x-gp::stat icon="calendar-check" :tone="$tone" :label="__('ui.attendance_rate')"
                    :value="$history['total'] === 0 ? '—' : rtrim(rtrim(number_format($pct, 1), '0'), '.').'%'"
                    :meter="$history['total'] === 0 ? null : $pct"
                    :hint="$history['present'].' / '.$history['total']"/>
        <x-gp::stat icon="circle-check" tone="success" :label="__('ui.present')" :value="(int) ($statusCounts['P'] ?? 0)"/>
        <x-gp::stat icon="clock" tone="warning" :label="__('ui.late')" :value="(int) ($statusCounts['L'] ?? 0)"/>
        <x-gp::stat icon="circle-xmark" tone="danger" :label="__('ui.absent')" :value="(int) ($statusCounts['A'] ?? 0)"/>
    </div>

    @if($history['total'] === 0)
        <x-gp::card>
            <x-gp::empty-state icon="calendar-check" :text="__('ui.gp_no_attendance')"/>
        </x-gp::card>
    @else
        <x-gp::table>
            <x-slot:head>
                <th>{{ __('ui.date') }}</th>
                <th>{{ __('ui.status') }}</th>
                <th>{{ __('ui.gp_note') }}</th>
            </x-slot:head>
            @foreach($history['rows'] as $row)
                @php $code = $row->status?->value; @endphp
                <tr>
                    <td data-primary class="strong">{{ F::date($row->date, 'D, d M Y') }}</td>
                    <td data-label="{{ __('ui.status') }}"><x-gp::badge :tone="F::attendanceTone($code)" :dot="true">{{ F::attendanceLabel($code) }}</x-gp::badge></td>
                    <td data-label="{{ __('ui.gp_note') }}">{{ $row->note ?: '—' }}</td>
                </tr>
            @endforeach
        </x-gp::table>
        <x-gp::pagination :paginator="$history['rows']"/>
    @endif
@endsection
