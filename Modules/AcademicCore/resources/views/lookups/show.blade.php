@extends('layouts.admin')
@section('title', $title)

@section('content')
<x-ui.page-head :title="$item->name" :subtitle="$title" :back="route($routeBase.'.index')">
    @can('academic.edit')
        <a href="{{ route($routeBase.'.edit', $item->id) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail>
    <div><dt>{{ __('ui.name') }}</dt><dd>{{ $item->name }}</dd></div>
    <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :status="$item->is_active ? 'active' : 'inactive'" :label="$item->is_active ? __('ui.active') : __('ui.inactive')" /></dd></div>
</x-ui.detail>
@endsection
