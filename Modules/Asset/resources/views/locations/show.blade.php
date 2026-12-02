@extends('layouts.admin')
@section('title', __('ui.asset_locations'))

@section('content')
<x-ui.page-head :title="$location->name" :subtitle="__('ui.asset_locations')" :back="route('assets.locations.index')">
    @can('assets.masters.edit')
        <a href="{{ route('assets.locations.edit', $location) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail>
    <div><dt>{{ __('ui.name') }}</dt><dd>{{ $location->name }}</dd></div>
    <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :status="$location->is_active ? 'active' : 'inactive'" /></dd></div>
    <div><dt>{{ __('ui.fixed_assets') }}</dt><dd>{{ $location->assets_count }}</dd></div>
</x-ui.detail>
@endsection
