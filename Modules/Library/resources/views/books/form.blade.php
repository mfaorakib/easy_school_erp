@extends('layouts.admin')
@section('title', __('ui.books'))

@section('content')
<x-ui.page-head :title="($book->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.books')" :back="route('library.books.index')" />

<x-form :action="$book->exists ? route('library.books.update', $book) : route('library.books.store')"
        :method="$book->exists ? 'PUT' : 'POST'" :model="$book" :cancel="route('library.books.index')">
    <x-form.input name="title" :label="__('a7.title')" required maxlength="200" col="6" />
    <x-form.input name="author" :label="__('a7.author')" maxlength="150" col="6" />
    <x-form.input name="publisher" :label="__('a7.publisher')" maxlength="150" col="6" />
    <x-form.input name="isbn" :label="__('a7.isbn')" maxlength="50" col="6" />
    <x-form.select name="book_category_id" :label="__('ui.category')" :options="$categories" col="4" />
    <x-form.input name="rack" :label="__('a7.rack')" maxlength="50" col="4" />
    <x-form.input name="quantity" :label="__('ui.quantity')" type="number" min="1" max="100000" step="1" required col="2" />
    <x-form.input name="price" :label="__('a7.price')" type="number" min="0" max="9999999.99" step="0.01" col="2" />
    <x-form.checkbox name="is_active" :label="__('ui.active')" :hint="__('a7.book_active_hint')" />
    @if($book->exists)
        <div class="es-field col-12"><p class="es-hint">{{ __('a7.available_now') }}: <strong>{{ $book->available }} / {{ $book->quantity }}</strong></p></div>
    @endif
</x-form>
@endsection
