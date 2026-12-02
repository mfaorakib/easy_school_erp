@extends('layouts.admin')
@section('title', __('ui.content_types'))

@section('content')
<x-ui.page-head :title="$type->name" :subtitle="__('ui.content_types')" :back="route('downloadcenter.types.index')">
    @can('download_center.edit')
        <a href="{{ route('downloadcenter.types.edit', $type) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail :items="[
    __('ui.name') => $type->name,
    __('ui.contents') => $type->contents_count,
]">
    <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :status="$type->is_active ? 'active' : 'inactive'" :label="$type->is_active ? __('ui.active') : __('ui.inactive')" /></dd></div>
</x-ui.detail>
@endsection
