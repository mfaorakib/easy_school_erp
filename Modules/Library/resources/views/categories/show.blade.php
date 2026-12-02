@extends('layouts.admin')
@section('title', __('ui.book_categories'))

@section('content')
<x-ui.page-head :title="$category->name" :subtitle="__('ui.book_categories')" :back="route('library.categories.index')">
    @can('library.edit')
        <a href="{{ route('library.categories.edit', $category) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail>
    <div><dt>{{ __('ui.name') }}</dt><dd>{{ $category->name }}</dd></div>
    <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :status="$category->is_active ? 'active' : 'inactive'" /></dd></div>
    <div><dt>{{ __('ui.books') }}</dt><dd><a href="{{ route('library.books.index', ['category_id' => $category->id]) }}">{{ $category->books_count }}</a></dd></div>
</x-ui.detail>
@endsection
