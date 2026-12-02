@extends('guardianportal::layouts.portal')

@section('title', __('ui.student_documents'))

@section('content')
    <x-gp::page-header :title="__('ui.student_documents')" :subtitle="$student->full_name"
                       :back="route('portal.children.show', $student->id)" :back-label="$student->full_name"/>

    @if($documents->isEmpty())
        <x-gp::card>
            <x-gp::empty-state icon="folder-open" :text="__('ui.no_documents_yet')"/>
        </x-gp::card>
    @else
        <x-gp::table>
            <x-slot:head>
                <th>{{ __('ui.name') }}</th>
                <th><span class="sr-only">{{ __('ui.actions') }}</span></th>
            </x-slot:head>
            @foreach($documents as $doc)
                <tr>
                    <td data-primary><i class="fa-solid fa-file-lines muted" aria-hidden="true" style="margin-inline-end:.5rem"></i>{{ optional($doc->type)->name ?? $doc->title }}</td>
                    <td class="cell-actions" data-label="">
                        <x-gp::button variant="ghost" size="sm" :href="route('portal.children.documents.file', [$student->id, $doc->id])" target="_blank" rel="noopener" icon="up-right-from-square">{{ __('ui.view') }}</x-gp::button>
                    </td>
                </tr>
            @endforeach
        </x-gp::table>
        <x-gp::pagination :paginator="$documents"/>
    @endif
@endsection
