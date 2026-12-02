@extends('layouts.admin')
@section('title', __('ui.board_candidates'))

@section('content')
<x-ui.page-head :title="__('ui.board_candidates')">
    @can('settings.view')
        <a href="{{ route('settings.board') }}" class="btn btn-ghost"><i class="fa-solid fa-gear" aria-hidden="true"></i>{{ __('ui.board_settings') }}</a>
    @endcan
    @foreach(['csv' => 'CSV', 'excel' => 'Excel', 'pdf' => 'PDF'] as $fmt => $label)
        <a class="btn btn-ghost"
           href="{{ route('exam.board.export', ['format' => $fmt, 'exam_type' => $examType, 'exam_year' => $examYear, 'class_id' => $classId]) }}"><i class="fa-solid fa-download" aria-hidden="true"></i>{{ $label }}</a>
    @endforeach
</x-ui.page-head>

{{-- The school's board identity; blank here means blank on every transcript. --}}
<x-ui.detail :items="[
    __('ui.eiin') => $school['eiin'],
    __('ui.board') => $school['board'] ? __('ui.board_'.$school['board']) : null,
    __('ui.school_code') => $school['school_code'],
    __('ui.centre_code') => $school['centre_code'],
]" />

@can('examination.marks.enter')
<div style="margin-top:1rem">
<x-form :action="route('exam.board.registerClass')" :submit="__('ui.board_register_class')">
    <x-form.section :title="__('ui.board_register_class')" :description="__('a5.board_register_hint')" />
    <x-form.select name="exam_type" :label="__('ui.exam_type')" :options="array_combine($examTypes, $examTypes)" :value="$examType" :blank="false" required col="3" />
    <x-form.input name="exam_year" type="number" :label="__('ui.exam_year')" min="2000" :max="(int) date('Y') + 2" :value="$examYear" required col="3" />
    <x-form.select name="class_id" :label="__('ui.class')" :options="$classes->pluck('name', 'id')" :value="$classId" required col="3" />
    <x-form.select name="section_id" :label="__('ui.section')" :options="$sections->pluck('name', 'id')" :placeholder="__('ui.all')" col="3" />
    <x-form.input name="group_name" :label="__('ui.board_group')" maxlength="40" placeholder="Science" col="6" />
    <x-form.input name="session" :label="__('ui.board_session')" maxlength="20" placeholder="2024-25" col="6" />
</x-form>
</div>
@endcan

@if($sittings->isNotEmpty())
    <p class="ui-head-sub" style="margin:1rem 0 .4rem">{{ __('ui.board_sitting') }}</p>
    <div class="ui-head-actions" style="margin-bottom:.8rem">
        @foreach($sittings as $s)
            <a class="btn btn-sm {{ $s->exam_type === $examType && (int) $s->exam_year === (int) $examYear ? '' : 'btn-ghost' }}"
               href="{{ route('exam.board.index', ['exam_type' => $s->exam_type, 'exam_year' => $s->exam_year]) }}">{{ $s->exam_type }} {{ $s->exam_year }} ({{ $s->total }})</a>
        @endforeach
    </div>
@endif

<x-ui.table :paginator="$candidates" :title="$examType.' '.$examYear" search trash selectable
            :bulk="route('exam.board.bulk')" bulk-can="examination.delete" :empty="__('ui.board_no_candidates')">
    <x-slot:filters>
        <x-form.select name="exam_type" :options="array_combine($examTypes, $examTypes)" :value="$examType" :blank="false" />
        <x-form.input name="exam_year" type="number" :value="$examYear" min="2000" :max="(int) date('Y') + 2" :aria-label="__('ui.exam_year')" style="width:6.5rem" />
        <x-form.select name="class_id" :options="$classes->pluck('name', 'id')" :value="$classId" :placeholder="__('ui.all').' — '.__('ui.class')" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.student') }}</th>
        <th>{{ __('a5.class_section') }}</th>
        <th>{{ __('ui.board_registration_no') }}</th>
        <th>{{ __('ui.board_roll') }}</th>
        <th>{{ __('ui.board_group') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($candidates as $r)
        @php($enrolment = $r->getRelation('enrolment'))
        <x-ui.tr :loop="$loop" :row="$r">
            <td>
                <div class="ui-cell-title">{{ $r->student?->full_name ?? '—' }}</div>
                <div class="ui-cell-sub">{{ __('ui.admission_no') }}: {{ $r->student?->admission_no ?? '—' }}</div>
            </td>
            <td>{{ $enrolment?->schoolClass?->name ?? '—' }}@if($enrolment?->section) · {{ $enrolment->section->name }}@endif</td>
            <td>{{ $r->registration_no ?? '—' }}</td>
            <td>{{ $r->board_roll ?? '—' }}</td>
            <td>{{ $r->group_name ?? '—' }}@if($r->session)<div class="ui-cell-sub">{{ $r->session }}</div>@endif</td>
            <td><x-ui.badge :status="$r->status" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('exam.board.transcript', $r->student_id)" view-can="examination.results.view"
                    :edit="route('exam.board.edit', $r)" edit-can="examination.marks.enter"
                    :delete="route('exam.board.destroy', $r)" delete-can="examination.marks.enter"
                    :restore="route('exam.board.restore', $r->id)" restore-can="examination.marks.enter"
                    :force="route('exam.board.force', $r->id)" force-can="examination.delete"
                    :trashed="$r->trashed()" :name="$r->student?->full_name" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
