@extends('layouts.admin')
@section('title', __('ui.shifts'))

@section('content')
<x-ui.page-head :title="$shift->name" :subtitle="__('ui.shifts')" :back="route('leave.shifts.index')">
    @can('leave.shifts.manage')
        <a href="{{ route('leave.shifts.edit', $shift) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail :items="[
    __('ui.name') => $shift->name,
    __('a2.time') => $shift->timeLabel(),
    __('ui.staff') => $staffCount,
]">
    <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :status="$shift->is_active ? 'active' : 'inactive'" :label="$shift->is_active ? __('ui.active') : __('ui.inactive')" /></dd></div>
</x-ui.detail>
@endsection
