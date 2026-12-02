@extends('layouts.admin')
@section('title', __('ui.item_categories'))

@section('content')
<x-ui.page-head :title="($category->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.item_categories')" :back="route('inventory.categories.index')" />

<x-form :action="$category->exists ? route('inventory.categories.update', $category) : route('inventory.categories.store')"
        :method="$category->exists ? 'PUT' : 'POST'" :model="$category" :cancel="route('inventory.categories.index')">
    <x-form.input name="name" :label="__('ui.name')" required maxlength="150" col="8" />
    <x-form.checkbox name="is_active" :label="__('ui.active')" col="4" />
</x-form>
@endsection
