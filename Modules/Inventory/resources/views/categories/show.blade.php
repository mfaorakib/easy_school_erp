@extends('layouts.admin')
@section('title', __('ui.item_categories'))

@section('content')
<x-ui.page-head :title="$category->name" :subtitle="__('ui.item_categories')" :back="route('inventory.categories.index')">
    @can('inventory.edit')
        <a href="{{ route('inventory.categories.edit', $category) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail>
    <div><dt>{{ __('ui.name') }}</dt><dd>{{ $category->name }}</dd></div>
    <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :status="$category->is_active ? 'active' : 'inactive'" /></dd></div>
    <div><dt>{{ __('ui.items') }}</dt><dd><a href="{{ route('inventory.items.index', ['category_id' => $category->id]) }}">{{ $category->items_count }}</a></dd></div>
</x-ui.detail>
@endsection
