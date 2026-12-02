@extends('layouts.admin')
@section('title', __('ui.items'))

@section('content')
<x-ui.page-head :title="($item->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.items')" :back="route('inventory.items.index')" />

<x-form :action="$item->exists ? route('inventory.items.update', $item) : route('inventory.items.store')"
        :method="$item->exists ? 'PUT' : 'POST'" :model="$item" :cancel="route('inventory.items.index')">
    <x-form.input name="name" :label="__('ui.name')" required maxlength="200" col="6" />
    <x-form.select name="item_category_id" :label="__('ui.category')" :options="$categories" col="6" />
    <x-form.input name="unit" :label="__('ui.unit')" maxlength="30" col="4" :placeholder="__('a7.unit_hint')" />
    <x-form.input name="description" :label="__('ui.description')" maxlength="255" col="8" />
    <x-form.checkbox name="is_active" :label="__('ui.active')" :hint="__('a7.item_active_hint')" />
    @if($item->exists)
        <div class="es-field col-12"><p class="es-hint">{{ __('a7.current_stock') }}: <strong>{{ $item->stock }}</strong></p></div>
    @endif
</x-form>
@endsection
