@extends('layouts.admin')
@section('title', __('ui.alumni'))

@section('content')
<x-ui.page-head :title="__('ui.alumni')">
    <x-ui.btn-add :href="route('alumni.create')" can="alumni.create" :label="__('ui.register_alumni')" />
</x-ui.page-head>

<x-ui.table :paginator="$alumni" search trash selectable :bulk="route('alumni.bulk')" bulk-can="alumni.delete">
    <x-slot:filters>
        <x-form.select name="passing_year" :options="$passingYears" :value="request('passing_year')" :placeholder="__('ui.passing_year').': '.__('ui.all')" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th class="col-num">{{ __('ui.passing_year') }}</th>
        <th>{{ __('ui.last_class') }}</th>
        <th>{{ __('ui.current_occupation') }}</th>
        <th>{{ __('ui.phone') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($alumni as $a)
        <x-ui.tr :loop="$loop" :row="$a">
            <td>
                <div class="ui-cell-main">
                    <span class="ui-avatar">{{ mb_strtoupper(mb_substr($a->name, 0, 1)) }}</span>
                    <div>
                        <div class="ui-cell-title">{{ $a->name }}</div>
                        <div class="ui-cell-sub">{{ $a->email ?: '—' }}</div>
                    </div>
                </div>
            </td>
            <td class="col-num">{{ $a->passing_year }}</td>
            <td>{{ $a->last_class ?: '—' }}</td>
            <td>{{ $a->current_occupation ?: '—' }}</td>
            <td>{{ $a->phone ?: '—' }}</td>
            <td><x-ui.badge :status="$a->is_active ? 'active' : 'inactive'" :label="$a->is_active ? __('ui.active') : __('ui.inactive')" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('alumni.show', $a)" view-can="alumni.view"
                    :edit="route('alumni.edit', $a)" edit-can="alumni.edit"
                    :delete="route('alumni.destroy', $a)" delete-can="alumni.delete"
                    :restore="route('alumni.restore', $a->id)"
                    :force="route('alumni.force', $a->id)"
                    :trashed="$a->trashed()" :name="$a->name" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
