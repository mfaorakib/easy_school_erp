@extends('layouts.admin')
@section('title', __('ui.designations'))

@section('content')
<x-ui.page-head :title="$designation->title" :subtitle="__('ui.designations')" :back="route('hr.designations.index')">
    @can('hr.edit')
        <a href="{{ route('hr.designations.edit', $designation) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail :items="[
    __('ui.name') => $designation->title,
    __('ui.staff') => $staffCount,
]">
    <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :status="$designation->is_active ? 'active' : 'inactive'" :label="$designation->is_active ? __('ui.active') : __('ui.inactive')" /></dd></div>
</x-ui.detail>
@endsection
