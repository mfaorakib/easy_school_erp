@extends('layouts.admin')
@section('title', __('ui.subjects'))

@section('content')
<x-ui.page-head :title="__('ui.subjects')">
    <x-ui.btn-add :href="route('academic.subjects.create')" can="academic.create" :label="__('a1.add_subject')" />
</x-ui.page-head>

<x-ui.table :paginator="$subjects" search trash selectable :bulk="route('academic.subjects.bulk')" bulk-can="academic.delete">
    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th>{{ __('a1.code') }}</th>
        <th>{{ __('ui.type') }}</th>
        <th class="col-num">{{ __('ui.pass_mark') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($subjects as $subject)
        <x-ui.tr :loop="$loop" :row="$subject">
            <td><div class="ui-cell-title">{{ $subject->name }}</div></td>
            <td>{{ $subject->code ?: '—' }}</td>
            <td>
                <x-ui.badge tone="muted" :label="$subject->type === 'practical' ? __('ui.practical') : __('ui.theory')" />
                @if($subject->has_practical)<x-ui.badge tone="info" :label="__('ui.has_practical')" />@endif
            </td>
            <td class="col-num">{{ $subject->pass_mark ?? '—' }}</td>
            <td><x-ui.badge :status="$subject->is_active ? 'active' : 'inactive'" :label="$subject->is_active ? __('ui.active') : __('ui.inactive')" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('academic.subjects.show', $subject)" view-can="academic.view"
                    :edit="route('academic.subjects.edit', $subject)" edit-can="academic.edit"
                    :delete="route('academic.subjects.destroy', $subject)" delete-can="academic.delete"
                    :restore="route('academic.subjects.restore', $subject->id)"
                    :force="route('academic.subjects.force', $subject->id)"
                    :trashed="$subject->trashed()" :name="$subject->name" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
