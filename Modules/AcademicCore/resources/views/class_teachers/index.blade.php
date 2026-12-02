@extends('layouts.admin')
@section('title', __('ui.class_teacher'))

@section('content')
<x-ui.page-head :title="__('ui.class_teacher')">
    <x-ui.btn-add :href="route('academic.class-teachers.create')" can="academic.create" :label="__('ui.assign')" />
</x-ui.page-head>

<x-ui.table :paginator="$assignments" search trash selectable :bulk="route('academic.class-teachers.bulk')" bulk-can="academic.delete">
    <x-slot:filters>
        <x-form.select name="class_id" :options="$classes" :value="request('class_id')" :placeholder="__('ui.class').': '.__('ui.all')" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.class') }}</th>
        <th>{{ __('ui.section') }}</th>
        <th>{{ __('a1.teachers') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($assignments as $a)
        <x-ui.tr :loop="$loop" :row="$a">
            <td><div class="ui-cell-title">{{ $a->schoolClass?->name ?? '—' }}</div></td>
            <td>{{ $a->section?->name ?? '—' }}</td>
            <td>
                @forelse($a->teachers as $t)
                    <x-ui.badge tone="info" :label="$t->full_name ?? $t->user?->name ?? '#'.$t->id" />
                @empty — @endforelse
            </td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('academic.class-teachers.show', $a)" view-can="academic.view"
                    :edit="route('academic.class-teachers.edit', $a)" edit-can="academic.edit"
                    :delete="route('academic.class-teachers.destroy', $a)" delete-can="academic.delete"
                    :restore="route('academic.class-teachers.restore', $a->id)"
                    :force="route('academic.class-teachers.force', $a->id)"
                    :trashed="$a->trashed()" :name="($a->schoolClass?->name ?? '').' — '.($a->section?->name ?? '')" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
