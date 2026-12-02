@extends('layouts.admin')
@section('title', __('ui.asset_categories'))

@section('content')
<x-ui.page-head :title="$category->name" :subtitle="__('ui.asset_categories')" :back="route('assets.categories.index')">
    @can('assets.masters.edit')
        <a href="{{ route('assets.categories.edit', $category) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail>
    <div><dt>{{ __('ui.name') }}</dt><dd>{{ $category->name }}</dd></div>
    <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :status="$category->is_active ? 'active' : 'inactive'" /></dd></div>
    <div><dt>{{ __('ui.fixed_assets') }}</dt><dd><a href="{{ route('assets.index', ['category_id' => $category->id]) }}">{{ $category->assets_count }}</a></dd></div>
</x-ui.detail>
@endsection
