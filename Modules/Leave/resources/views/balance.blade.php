@extends('layouts.admin')
@section('title', __('ui.leave_balance'))

@section('content')
<x-ui.page-head :title="__('ui.leave_balance')" />

<x-form method="GET" :action="route('leave.balance')" :submit="__('ui.view')">
    <x-form.select name="staff_id" :label="__('ui.staff')" :options="$staff" :value="$staffId" :placeholder="__('a2.select_staff')" col="6" />
</x-form>

@if(! is_null($sheet))
<x-ui.table :title="$staffId ? ($staff[$staffId] ?? null) : null" :empty="__('ui.no_records')">
    <x-slot:head>
        <th>{{ __('ui.leave_types') }}</th>
        <th class="col-num">{{ __('ui.days_allowed') }}</th>
        <th class="col-num">{{ __('ui.used') }}</th>
        <th class="col-num">{{ __('ui.remaining') }}</th>
    </x-slot:head>
    @foreach($sheet as $row)
        <x-ui.tr :loop="$loop" :id="$row['type']->id" :trashed="false">
            <td><div class="ui-cell-title">{{ $row['type']->name }}</div></td>
            <td class="col-num">{{ $row['allowed'] }}</td>
            <td class="col-num">{{ $row['used'] }}</td>
            <td class="col-num"><x-ui.badge :tone="$row['remaining'] > 0 ? 'success' : 'danger'" :label="(string) $row['remaining']" /></td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endif
@endsection
