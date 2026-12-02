@extends('layouts.admin')
@section('title', __('ui.students'))

@section('content')
<x-ui.page-head :title="__('ui.students')">
    @can('students.view')
        @include('partials.export-menu', ['route' => 'academic.students.export', 'params' => ['class_id' => $classId, 'section_id' => $sectionId]])
    @endcan
    <x-ui.btn-add :href="route('academic.students.create')" can="students.create" :label="__('a1.new_admission')" />
</x-ui.page-head>

<x-ui.table :paginator="$students" :search="__('a1.search_students_ph')" trash selectable :bulk="route('academic.students.bulk')" bulk-can="students.delete">
    <x-slot:filters>
        <x-form.select name="class_id" :options="$classes" :value="$classId" :placeholder="__('ui.class').': '.__('ui.all')" />
        <x-form.select name="section_id" :options="$sections" :value="$sectionId" :placeholder="__('ui.section').': '.__('ui.all')" />
        <x-form.select name="status" :options="['active' => __('ui.active'), 'inactive' => __('ui.inactive'), 'all' => __('ui.all')]" :value="$status" :blank="false" />
    </x-slot:filters>
    <x-slot:head>
        <th class="col-num">{{ __('a1.adm_no') }}</th>
        <th>{{ __('ui.student') }}</th>
        <th>{{ __('ui.class') }}</th>
        <th>{{ __('ui.section') }}</th>
        <th class="col-num">{{ __('ui.roll') }}</th>
        <th>{{ __('ui.guardian') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($students as $student)
        @php($rec = $student->liveRecord->first())
        <x-ui.tr :loop="$loop" :row="$student">
            <td class="col-num">{{ $student->admission_no }}</td>
            <td>
                <div class="ui-cell-main">
                    <span class="ui-avatar">{{ mb_strtoupper(mb_substr($student->full_name, 0, 1)) }}</span>
                    <div>
                        <div class="ui-cell-title">{{ $student->full_name }}</div>
                        <div class="ui-cell-sub">{{ $student->unique_id ?: ($student->mobile ?: '—') }}</div>
                    </div>
                </div>
            </td>
            <td>{{ $rec?->schoolClass?->name ?? '—' }}</td>
            <td>{{ $rec?->section?->name ?? '—' }}</td>
            <td class="col-num">{{ $rec?->roll_no ?? '—' }}</td>
            <td>{{ $student->guardian?->guardian_name ?? '—' }}</td>
            <td><x-ui.badge :status="$student->is_active ? 'active' : 'inactive'" :label="$student->is_active ? __('ui.active') : __('ui.inactive')" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('academic.students.show', $student)" view-can="students.view"
                    :edit="route('academic.students.edit', $student)" edit-can="students.edit"
                    :delete="route('academic.students.destroy', $student)" delete-can="students.delete"
                    :restore="route('academic.students.restore', $student->id)"
                    :force="route('academic.students.force', $student->id)"
                    :trashed="$student->trashed()" :name="$student->full_name">
                    @if(! $student->trashed())
                        @can('students.view')
                            <a href="{{ route('academic.students.documents.index', $student) }}" class="ui-act is-extra" title="{{ __('ui.student_documents') }}"><i class="fa-solid fa-folder-open" aria-hidden="true"></i><span>{{ __('ui.student_documents') }}</span></a>
                        @endcan
                        @can('students.delete')
                            <form method="POST" action="{{ route('academic.students.status', $student) }}"
                                  data-confirm="{{ __($student->is_active ? 'a1.confirm_deactivate' : 'a1.confirm_activate', ['name' => $student->full_name]) }}" data-confirm-tone="neutral"
                                  data-confirm-ok="{{ $student->is_active ? __('a1.deactivate') : __('a1.activate') }}">
                                @csrf
                                <button type="submit" class="ui-act is-extra" title="{{ $student->is_active ? __('a1.deactivate') : __('a1.activate') }}" aria-label="{{ $student->is_active ? __('a1.deactivate') : __('a1.activate') }}"><i class="fa-solid {{ $student->is_active ? 'fa-user-slash' : 'fa-user-check' }}" aria-hidden="true"></i><span>{{ $student->is_active ? __('a1.deactivate') : __('a1.activate') }}</span></button>
                            </form>
                        @endcan
                    @endif
                </x-ui.row-actions>
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
