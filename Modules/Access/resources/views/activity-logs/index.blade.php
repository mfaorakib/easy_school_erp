@extends('layouts.admin')
@section('title', __('ui.activity_log'))

@section('content')
<x-ui.page-head :title="__('ui.activity_log')" :subtitle="__('a11.log_hint')" />

{{-- View-only on purpose: an audit trail can't be edited, deleted or trashed. --}}
<x-ui.table :paginator="$logs" search>
    <x-slot:filters>
        <x-form.select name="action" :options="$actions" :value="request('action')" :placeholder="__('a11.all_actions')" />
        <x-form.input type="date" name="from" :value="request('from')" :aria-label="__('ui.from')" min="2000-01-01" max="2100-12-31" />
        <x-form.input type="date" name="to" :value="request('to')" :aria-label="__('ui.to')" min="2000-01-01" max="2100-12-31" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.date') }}</th>
        <th>{{ __('ui.user') }}</th>
        <th>{{ __('ui.action') }}</th>
        <th>{{ __('ui.description') }}</th>
        <th>IP</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($logs as $log)
        <x-ui.tr :loop="$loop" :id="$log->id">
            <td>{{ $log->created_at?->format('Y-m-d H:i:s') }}</td>
            <td>{{ $log->causer_name ?? '—' }}</td>
            <td><x-ui.badge tone="muted" :label="$log->action" /></td>
            <td>{{ $log->description }}</td>
            <td>{{ $log->ip_address ?: '—' }}</td>
            <td class="ui-actions-cell">
                <x-ui.row-actions :view="route('access.activity-logs.show', $log)" :name="$log->action" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
