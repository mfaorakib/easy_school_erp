@extends('layouts.admin')
@section('title', __('ui.item_stores'))

@section('content')
<x-ui.page-head :title="($store->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.item_stores')" :back="route('inventory.stores.index')" />

<x-form :action="$store->exists ? route('inventory.stores.update', $store) : route('inventory.stores.store')"
        :method="$store->exists ? 'PUT' : 'POST'" :model="$store" :cancel="route('inventory.stores.index')">
    <x-form.input name="name" :label="__('ui.name')" required maxlength="150" col="6" />
    <x-form.input name="code" :label="__('a7.code')" maxlength="50" col="6" />
    <x-form.checkbox name="is_active" :label="__('ui.active')" />
</x-form>
@endsection
