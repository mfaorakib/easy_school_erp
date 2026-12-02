@extends('layouts.admin')
@section('title', __('ui.book_categories'))

@section('content')
<x-ui.page-head :title="__('ui.book_categories')">
    <x-ui.btn-add :href="route('library.categories.create')" can="library.create" />
</x-ui.page-head>

<x-ui.table :paginator="$categories" search trash selectable
            :bulk="route('library.categories.bulk')" bulk-can="library.delete">
    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th class="col-num">{{ __('ui.books') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($categories as $c)
        <x-ui.tr :loop="$loop" :row="$c">
            <td><div class="ui-cell-title">{{ $c->name }}</div></td>
            <td class="col-num">{{ $c->books_count }}</td>
            <td><x-ui.badge :status="$c->is_active ? 'active' : 'inactive'" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('library.categories.show', $c)" view-can="library.view"
                    :edit="route('library.categories.edit', $c)" edit-can="library.edit"
                    :delete="route('library.categories.destroy', $c)" delete-can="library.delete"
                    :restore="route('library.categories.restore', $c->id)"
                    :force="route('library.categories.force', $c->id)"
                    :trashed="$c->trashed()" :name="$c->name" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
