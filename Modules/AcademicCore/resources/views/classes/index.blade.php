@extends('layouts.admin')
@section('title', __('ui.classes'))

@section('content')
<x-ui.page-head :title="__('ui.classes')">
    <x-ui.btn-add :href="route('academic.classes.create')" can="academic.create" :label="__('a1.add_class')" />
</x-ui.page-head>

<x-ui.table :paginator="$classes" search trash selectable :bulk="route('academic.classes.bulk')" bulk-can="academic.delete">
    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th>{{ __('ui.sections') }}</th>
        <th class="col-num">{{ __('ui.pass_mark') }}</th>
        <th class="col-num">{{ __('a1.position') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($classes as $class)
        <x-ui.tr :loop="$loop" :row="$class">
            <td><div class="ui-cell-title">{{ $class->name }}</div></td>
            <td>
                @forelse($class->sections as $s)<x-ui.badge tone="muted" :label="$s->name" /> @empty — @endforelse
            </td>
            <td class="col-num">{{ $class->pass_mark ?? '—' }}</td>
            <td class="col-num">{{ $class->position }}</td>
            <td><x-ui.badge :status="$class->is_active ? 'active' : 'inactive'" :label="$class->is_active ? __('ui.active') : __('ui.inactive')" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('academic.classes.show', $class)" view-can="academic.view"
                    :edit="route('academic.classes.edit', $class)" edit-can="academic.edit"
                    :delete="route('academic.classes.destroy', $class)" delete-can="academic.delete"
                    :restore="route('academic.classes.restore', $class->id)"
                    :force="route('academic.classes.force', $class->id)"
                    :trashed="$class->trashed()" :name="$class->name" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
