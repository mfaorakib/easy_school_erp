@extends('layouts.admin')
@section('title', $student->full_name)

@section('content')
@include('academiccore::students.profile.styles')

<div class="sp-profile">
<x-ui.page-head :title="$student->full_name" :subtitle="__('a1.adm_no').' '.$student->admission_no.($student->unique_id ? ' · '.$student->unique_id : '')" :back="route('academic.students.index')">
    @can('students.view')
        <a href="{{ route('academic.students.documents.index', $student) }}" class="btn btn-ghost"><i class="fa-solid fa-folder-open" aria-hidden="true"></i>{{ __('ui.student_documents') }}</a>
    @endcan
    @can('students.edit')
        <a href="{{ route('academic.students.edit', $student) }}" class="btn"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
    @can('students.delete')
        <form method="POST" action="{{ route('academic.students.status', $student) }}" style="display:inline"
              data-confirm="{{ __($student->is_active ? 'a1.confirm_deactivate' : 'a1.confirm_activate', ['name' => $student->full_name]) }}" data-confirm-tone="neutral"
              data-confirm-ok="{{ $student->is_active ? __('a1.deactivate') : __('a1.activate') }}">
            @csrf
            <button type="submit" class="btn btn-ghost"><i class="fa-solid {{ $student->is_active ? 'fa-user-slash' : 'fa-user-check' }}" aria-hidden="true"></i>{{ $student->is_active ? __('a1.deactivate') : __('a1.activate') }}</button>
        </form>
        <form method="POST" action="{{ route('academic.students.destroy', $student) }}" style="display:inline"
              data-confirm="{{ __('kit.confirm_delete', ['name' => '“'.$student->full_name.'”']) }}" data-confirm-ok="{{ __('ui.delete') }}">
            @csrf @method('DELETE')
            <button type="submit" class="btn btn-danger"><i class="fa-solid fa-trash" aria-hidden="true"></i>{{ __('ui.delete') }}</button>
        </form>
    @endcan
</x-ui.page-head>

@if(! $student->is_active)
    <div class="card"><x-ui.badge tone="danger" :label="__('ui.inactive')" /> <span class="ui-cell-sub">{{ __('a1.student_inactive_note') }}</span></div>
@endif
@if(! empty($history))
    <div class="card"><span class="ui-cell-sub"><i class="fa-solid fa-circle-info" aria-hidden="true"></i> {{ __('a1.student_has_history', ['why' => implode(', ', $history)]) }}</span></div>
@endif

@include('academiccore::students.profile.header')
@include('academiccore::students.profile.nav')

@if($tab !== 'documents')
    @if(\Modules\AcademicCore\Services\StudentProfile\ProfileTabs::isExtension($tab))
        {{-- extension tab: one self-contained partial (see ProfileTabs::EXTENSIONS) --}}
        @includeIf(\Modules\AcademicCore\Services\StudentProfile\ProfileTabs::EXTENSION_VIEW.$tab)
    @else
        @include('academiccore::students.profile.tabs.'.$tab)
    @endif
@endif
</div>

@if($tab === 'documents')
@php($documents = $d['documents'])
@include('academiccore::students.profile.tabs.documents_issued')
{{-- Documents — not year-scoped, always shows all of them --}}
<x-ui.table :paginator="$documents" :title="__('ui.student_documents')" :per-page="false" :empty="__('ui.no_documents_yet')">
    <x-slot:head>
        <th>{{ __('ui.student_documents') }}</th><th>{{ __('ui.date') }}</th><th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>
    @foreach($documents as $doc)
        <x-ui.tr :loop="$loop">
            <td><div class="ui-cell-title">{{ $doc->type?->name ?? $doc->title }}</div></td>
            <td>{{ $doc->created_at->format('d M Y') }}</td>
            <td class="ui-actions-cell">
                <x-ui.row-actions :view="$doc->url()" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endif
@endsection
