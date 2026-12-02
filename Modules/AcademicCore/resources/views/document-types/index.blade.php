@extends('layouts.admin')
@section('title', __('ui.document_types'))

@section('content')
<x-ui.page-head :title="__('ui.document_types')">
    <x-ui.btn-add :href="route('academic.document-types.create')" can="academic.create" />
</x-ui.page-head>

<x-ui.table :paginator="$documentTypes" search trash selectable :bulk="route('academic.document-types.bulk')" bulk-can="academic.delete">
    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th>{{ __('ui.required') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-num">{{ __('a1.sort_order') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($documentTypes as $documentType)
        <x-ui.tr :loop="$loop" :row="$documentType">
            <td><div class="ui-cell-title">{{ $documentType->name }}</div></td>
            <td><x-ui.badge :tone="$documentType->is_required ? 'warning' : 'muted'" :label="$documentType->is_required ? __('ui.required') : __('ui.optional')" /></td>
            <td><x-ui.badge :status="$documentType->is_active ? 'active' : 'inactive'" :label="$documentType->is_active ? __('ui.active') : __('ui.inactive')" /></td>
            <td class="col-num">{{ $documentType->sort_order }}</td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('academic.document-types.show', $documentType)" view-can="academic.view"
                    :edit="route('academic.document-types.edit', $documentType)" edit-can="academic.edit"
                    :delete="route('academic.document-types.destroy', $documentType)" delete-can="academic.delete"
                    :restore="route('academic.document-types.restore', $documentType->id)"
                    :force="route('academic.document-types.force', $documentType->id)"
                    :trashed="$documentType->trashed()" :name="$documentType->name" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
