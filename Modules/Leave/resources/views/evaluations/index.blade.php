@extends('layouts.admin')
@section('title', __('ui.evaluations'))

@section('content')
<x-ui.page-head :title="__('ui.evaluations')">
    <x-ui.btn-add :href="route('leave.evaluations.create')" can="leave.evaluation.manage" />
</x-ui.page-head>

<x-ui.table :paginator="$evaluations" :search="__('a2.search_evaluations')" trash selectable
            :bulk="route('leave.evaluations.bulk')" bulk-can="leave.evaluation.manage">
    <x-slot:head>
        <th>{{ __('ui.staff') }}</th>
        <th>{{ __('ui.term') }}</th>
        <th>{{ __('ui.date') }}</th>
        <th class="col-num">{{ __('ui.total_score') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($evaluations as $e)
        <x-ui.tr :loop="$loop" :row="$e">
            <td><div class="ui-cell-title">{{ optional($e->staff)->displayName() ?? '—' }}</div></td>
            <td>{{ $e->term ?: '—' }}</td>
            <td>{{ $e->evaluation_date?->format('d M Y') }}</td>
            <td class="col-num"><x-ui.badge tone="info" :label="number_format($e->total_score, 2)" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('leave.evaluations.show', $e)" view-can="leave.evaluation.manage"
                    :edit="route('leave.evaluations.edit', $e)" edit-can="leave.evaluation.manage"
                    :delete="route('leave.evaluations.destroy', $e)" delete-can="leave.evaluation.manage"
                    :restore="route('leave.evaluations.restore', $e->id)"
                    :force="route('leave.evaluations.force', $e->id)"
                    :trashed="$e->trashed()" :name="optional($e->staff)->displayName()" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
