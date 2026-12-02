@extends('layouts.admin')
@section('title', __('ui.sections'))

@section('content')
<x-ui.page-head :title="__('ui.sections')">
    <x-ui.btn-add :href="route('academic.sections.create')" can="academic.create" :label="__('a1.add_section')" />
</x-ui.page-head>

<x-ui.table :paginator="$sections" search trash selectable :bulk="route('academic.sections.bulk')" bulk-can="academic.delete">
    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th class="col-num">{{ __('ui.capacity') }}</th>
        <th class="col-num">{{ __('ui.classes') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($sections as $section)
        <x-ui.tr :loop="$loop" :row="$section">
            <td><div class="ui-cell-title">{{ $section->name }}</div></td>
            <td class="col-num">{{ $section->capacity ?? '—' }}</td>
            <td class="col-num">{{ $section->classes_count }}</td>
            <td><x-ui.badge :status="$section->is_active ? 'active' : 'inactive'" :label="$section->is_active ? __('ui.active') : __('ui.inactive')" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('academic.sections.show', $section)" view-can="academic.view"
                    :edit="route('academic.sections.edit', $section)" edit-can="academic.edit"
                    :delete="route('academic.sections.destroy', $section)" delete-can="academic.delete"
                    :restore="route('academic.sections.restore', $section->id)"
                    :force="route('academic.sections.force', $section->id)"
                    :trashed="$section->trashed()" :name="$section->name" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
