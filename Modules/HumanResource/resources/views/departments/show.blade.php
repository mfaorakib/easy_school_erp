@extends('layouts.admin')
@section('title', __('ui.departments'))

@section('content')
<x-ui.page-head :title="$department->name" :subtitle="__('ui.departments')" :back="route('hr.departments.index')">
    @can('hr.edit')
        <a href="{{ route('hr.departments.edit', $department) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail :items="[
    __('ui.name') => $department->name,
    __('ui.staff') => $staffCount,
]">
    <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :status="$department->is_active ? 'active' : 'inactive'" :label="$department->is_active ? __('ui.active') : __('ui.inactive')" /></dd></div>
</x-ui.detail>
@endsection
