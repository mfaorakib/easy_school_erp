@extends('layouts.admin')
@section('title', __('ui.book_categories'))

@section('content')
<x-ui.page-head :title="($category->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.book_categories')" :back="route('library.categories.index')" />

<x-form :action="$category->exists ? route('library.categories.update', $category) : route('library.categories.store')"
        :method="$category->exists ? 'PUT' : 'POST'" :model="$category" :cancel="route('library.categories.index')">
    <x-form.input name="name" :label="__('ui.name')" required maxlength="150" col="8" />
    <x-form.checkbox name="is_active" :label="__('ui.active')" col="4" />
</x-form>
@endsection
