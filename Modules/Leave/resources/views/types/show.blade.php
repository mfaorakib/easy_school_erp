@extends('layouts.admin')
@section('title', __('ui.leave_types'))

@section('content')
<x-ui.page-head :title="$type->name" :subtitle="__('ui.leave_types')" :back="route('leave.types.index')">
    @can('leave.types.manage')
        <a href="{{ route('leave.types.edit', $type) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail :items="[
    __('ui.name') => $type->name,
    __('ui.days_allowed') => $type->days_allowed,
    __('a2.staff_requests') => $staffRequests,
    __('a2.student_requests') => $studentRequests,
]">
    <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :status="$type->is_active ? 'active' : 'inactive'" :label="$type->is_active ? __('ui.active') : __('ui.inactive')" /></dd></div>
    <div><dt>{{ __('a2.for_students') }}</dt><dd><x-ui.badge :tone="$type->for_students ? 'info' : 'muted'" :label="$type->for_students ? __('a2.yes') : __('a2.no')" /></dd></div>
</x-ui.detail>
@endsection
