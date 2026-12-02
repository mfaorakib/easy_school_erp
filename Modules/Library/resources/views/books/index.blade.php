@extends('layouts.admin')
@section('title', __('ui.books'))

@section('content')
<x-ui.page-head :title="__('ui.books')">
    @include('partials.export-menu', ['route' => 'library.books.export', 'params' => array_filter(['q' => request('q'), 'category_id' => request('category_id')])])
    <x-ui.btn-add :href="route('library.books.create')" can="library.create" />
</x-ui.page-head>

<x-ui.table :paginator="$books" :search="__('a7.books_search_ph')" trash selectable
            :bulk="route('library.books.bulk')" bulk-can="library.delete">
    <x-slot:filters>
        <x-form.select name="category_id" :options="$categories" :value="request('category_id')" :placeholder="__('a7.all_categories')" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('a7.title') }}</th>
        <th>{{ __('ui.category') }}</th>
        <th>{{ __('a7.rack') }}</th>
        <th class="col-num">{{ __('ui.quantity') }}</th>
        <th class="col-num">{{ __('ui.available') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($books as $b)
        <x-ui.tr :loop="$loop" :row="$b">
            <td>
                <div class="ui-cell-title">{{ $b->title }}</div>
                @if($b->author)<div class="ui-cell-sub">{{ $b->author }}</div>@endif
            </td>
            <td>{{ $b->category?->name ?? '—' }}</td>
            <td>{{ $b->rack ?: '—' }}</td>
            <td class="col-num">{{ $b->quantity }}</td>
            <td class="col-num"><x-ui.badge :tone="$b->available > 0 ? 'success' : 'danger'">{{ $b->available }}</x-ui.badge></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('library.books.show', $b)" view-can="library.view"
                    :edit="route('library.books.edit', $b)" edit-can="library.edit"
                    :delete="route('library.books.destroy', $b)" delete-can="library.delete"
                    :restore="route('library.books.restore', $b->id)"
                    :force="route('library.books.force', $b->id)"
                    :trashed="$b->trashed()" :name="$b->title" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
