@extends('layouts.admin')
@section('title', __('ui.student_documents'))

@section('content')
<x-ui.page-head :title="$student->full_name.' — '.__('ui.student_documents')" :back="route('academic.students.show', $student)" />

@can('students.edit')
<x-form :action="route('academic.students.documents.store', $student->id)" :files="true" :submit="__('ui.upload_document')">
    <x-form.section :title="__('ui.upload_document')" />
    <x-form.select name="document_type_id" :label="__('ui.document_types')" :options="$types" :placeholder="__('a1.other_custom')" col="4" />
    <x-form.input name="title" :label="__('a1.title')" maxlength="150" :placeholder="__('a1.title_only_if_no_type')" col="4" />
    <x-form.file name="file" :label="__('ui.file')" accept="image/*,.pdf" required :hint="__('a1.doc_file_hint')" col="4" />
</x-form>
@endcan

<x-ui.table :paginator="$documents" search trash selectable :bulk="route('academic.student-documents.bulk')" bulk-can="students.delete" :empty="request()->boolean('trashed') ? null : __('ui.no_documents_yet')">
    <x-slot:head>
        <th>{{ __('ui.student_documents') }}</th>
        <th>{{ __('a1.uploaded') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($documents as $doc)
        <x-ui.tr :loop="$loop" :row="$doc">
            <td><div class="ui-cell-title">{{ $doc->type?->name ?? $doc->title }}</div>@if($doc->type && $doc->title && $doc->title !== $doc->type->name)<div class="ui-cell-sub">{{ $doc->title }}</div>@endif</td>
            <td>{{ $doc->created_at->format('d M Y') }}</td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="$doc->url()" view-can="students.view"
                    :delete="route('academic.students.documents.destroy', [$student->id, $doc->id])" delete-can="students.delete"
                    :restore="route('academic.student-documents.restore', $doc->id)"
                    :force="route('academic.student-documents.force', $doc->id)"
                    :trashed="$doc->trashed()" :name="$doc->type?->name ?? $doc->title" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
