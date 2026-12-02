@extends('layouts.admin')
@section('title', __('ui.subject_assign'))

@section('content')
<x-ui.page-head :title="__('ui.subject_assign')" />

{{-- Pick the class (and one section, or all of them) to assign subjects to --}}
<div class="card">
    <form method="GET" action="{{ route('academic.subject-assignments.index') }}" class="ui-filter" data-auto-submit>
        <x-form.select name="class_id" :options="$classes" :value="$classId" :placeholder="__('ui.class')" />
        <x-form.select name="section_id" :options="$sections" :value="$sectionId" :placeholder="__('a1.all_sections')" />
        <button class="btn btn-sm" type="submit"><i class="fa-solid fa-filter" aria-hidden="true"></i>{{ __('ui.load') }}</button>
    </form>
</div>

@can('academic.edit')
@if($classId)
<x-form :action="route('academic.subject-assignments.store')" :grid="false" :submit="__('ui.assign')">
    <input type="hidden" name="class_id" value="{{ $classId }}">
    <input type="hidden" name="section_id" value="{{ $sectionId }}">
    <x-form.section :title="__('a1.assign_subjects')" :description="$sectionId ? __('a1.assign_prefilled_hint') : __('a1.assign_all_sections_hint')" />
    <p class="es-hint">{{ __('a1.group_hint') }}</p>

    <table>
        <thead><tr>
            <th class="col-check"></th>
            <th>{{ __('ui.subject') }}</th>
            <th>{{ __('ui.teacher') }}</th>
            <th>{{ __('ui.group') }}</th>
        </tr></thead>
        <tbody>
        @foreach($subjects as $subject)
            @php($row = $prefill->get($subject->id))
            <tr>
                <td class="col-check"><input type="checkbox" name="subjects[]" value="{{ $subject->id }}" aria-label="{{ $subject->name }}" @checked($row !== null)></td>
                <td>{{ $subject->name }} <x-ui.badge tone="muted" :label="$subject->type === 'practical' ? __('ui.practical') : __('ui.theory')" /></td>
                <td>
                    <select name="teachers[{{ $subject->id }}]" aria-label="{{ __('ui.teacher') }}">
                        <option value="">— {{ empty($teachers) ? __('a1.no_teachers_short') : __('a1.unassigned') }} —</option>
                        @foreach($teachers as $tid => $tname)
                            <option value="{{ $tid }}" @selected($row && (int) $row->teacher_id === (int) $tid)>{{ $tname }}</option>
                        @endforeach
                    </select>
                </td>
                <td>
                    <select name="groups[{{ $subject->id }}]" aria-label="{{ __('ui.group') }}">
                        <option value="">{{ __('a1.every_student') }}</option>
                        @foreach($groups as $gid => $gname)
                            <option value="{{ $gid }}" @selected($row && (int) $row->student_group_id === (int) $gid)>{{ $gname }}</option>
                        @endforeach
                    </select>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
</x-form>
@endif
@endcan

<x-ui.table :paginator="$existing" search trash selectable :bulk="route('academic.subject-assignments.bulk')" bulk-can="academic.delete" :title="__('a1.current_assignments')">
    <x-slot:filters>
        {{-- keep the class / section chosen above when searching or switching to the Trash tab --}}
        @if($classId)<input type="hidden" name="class_id" value="{{ $classId }}">@endif
        @if($sectionId)<input type="hidden" name="section_id" value="{{ $sectionId }}">@endif
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.class') }}</th>
        <th>{{ __('ui.section') }}</th>
        <th>{{ __('ui.subject') }}</th>
        <th>{{ __('ui.teacher') }}</th>
        <th>{{ __('ui.group') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($existing as $a)
        <x-ui.tr :loop="$loop" :row="$a">
            <td>{{ $a->schoolClass?->name ?? '—' }}</td>
            <td>{{ $a->section?->name ?? '—' }}</td>
            <td><div class="ui-cell-title">{{ $a->subject?->name ?? '—' }}</div></td>
            <td>{{ $a->teacher?->full_name ?? $a->teacher?->user?->name ?? '—' }}</td>
            <td>{{ $a->studentGroup?->name ?? __('a1.every_student') }}</td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('academic.subject-assignments.show', $a)" view-can="academic.view"
                    :edit="route('academic.subject-assignments.index', ['class_id' => $a->class_id, 'section_id' => $a->section_id])" edit-can="academic.edit"
                    :delete="route('academic.subject-assignments.destroy', $a)" delete-can="academic.delete"
                    :restore="route('academic.subject-assignments.restore', $a->id)"
                    :force="route('academic.subject-assignments.force', $a->id)"
                    :trashed="$a->trashed()" :name="($a->subject?->name ?? '').' — '.($a->schoolClass?->name ?? '').' '.($a->section?->name ?? '')" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
