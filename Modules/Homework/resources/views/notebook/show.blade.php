@extends('layouts.admin')
@section('title', __('p7.title_show'))

@section('content')
@php($pct = $check->total_students > 0 ? (int) round($check->checked_count * 100 / $check->total_students) : null)
<x-ui.page-head :title="__('p7.title_show').' — '.$check->check_date?->format('d M Y')"
                :subtitle="$check->schoolClass?->name.' '.$check->section?->name.' · '.$check->subject?->name"
                :back="route('homework.notebook.index')">
    @can('homework.edit')
        <a href="{{ route('homework.notebook.edit', $check) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail :items="[
    __('ui.date') => $check->check_date?->format('d M Y'),
    __('ui.teacher') => $check->teacher?->displayName(),
    __('ui.class') => $check->schoolClass?->name,
    __('ui.section') => $check->section?->name,
    __('ui.subject') => $check->subject?->name,
    __('p7.kind') => $check->kindLabel(),
    __('p7.checked') => $check->checked_count.' / '.$check->total_students.($pct !== null ? ' ('.$pct.'%)' : ''),
    __('p7.recorded_by') => $check->recorder?->name,
]">
    <div class="is-wide"><dt>{{ __('p7.remarks') }}</dt><dd>{{ $check->remarks ?: '—' }}</dd></div>
</x-ui.detail>

@if($hasDetail)
    <div class="ui-head-actions" style="margin:.2rem 0 .8rem">
        @foreach(\Modules\Homework\Models\NotebookCheckStudent::STATUSES as $st)
            @if(($statusCounts[$st] ?? 0) > 0)
                <x-ui.badge :tone="match($st) { 'checked' => 'success', 'incomplete' => 'warning', 'not_submitted' => 'danger', default => 'muted' }">{{ __('p7.status_'.$st) }}: {{ $statusCounts[$st] }}</x-ui.badge>
            @endif
        @endforeach
    </div>

    <x-ui.table :paginator="$students" :title="__('p7.per_student')">
        <x-slot:head>
            <th class="col-fit">{{ __('ui.roll') }}</th>
            <th>{{ __('ui.student') }}</th>
            <th>{{ __('ui.status') }}</th>
            <th>{{ __('p7.remark') }}</th>
            <th class="col-num">{{ __('ui.marks') }}</th>
            <th>{{ __('ui.grade') }}</th>
        </x-slot:head>
        @foreach($students as $row)
            <x-ui.tr :loop="$loop" :id="$row->id" :trashed="false">
                <td class="col-fit">{{ $rolls[$row->student_id] ?? '—' }}</td>
                <td>
                    <div class="ui-cell-title">{{ $row->student?->full_name ?? '#'.$row->student_id }}</div>
                    @if($row->student?->admission_no)<div class="ui-cell-sub">{{ $row->student->admission_no }}</div>@endif
                </td>
                <td><x-ui.badge :tone="match($row->status) { 'checked' => 'success', 'incomplete' => 'warning', 'not_submitted' => 'danger', default => 'muted' }">{{ $row->statusLabel() }}</x-ui.badge></td>
                <td>{{ $row->remark ?: '—' }}</td>
                <td class="col-num">{{ $row->marks !== null ? (0 + $row->marks) : '—' }}</td>
                <td>{{ $row->grade ?: '—' }}</td>
            </x-ui.tr>
        @endforeach
    </x-ui.table>
@else
    <div class="card"><x-ui.empty :text="__('p7.no_detail')" icon="fa-clipboard-check" /></div>
@endif
@endsection
