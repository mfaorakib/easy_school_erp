@extends('layouts.admin')
@section('title', __('ui.asset_categories'))

@section('content')
<x-ui.page-head :title="($category->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.asset_categories')" :back="route('assets.categories.index')" />

<x-form :action="$category->exists ? route('assets.categories.update', $category) : route('assets.categories.store')"
        :method="$category->exists ? 'PUT' : 'POST'" :model="$category" :cancel="route('assets.categories.index')">
    <x-form.input name="name" :label="__('ui.name')" required maxlength="150" col="8" />
    <x-form.checkbox name="is_active" :label="__('ui.active')" col="4" />
</x-form>
@endsection
