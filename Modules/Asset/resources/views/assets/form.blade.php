@extends('layouts.admin')
@section('title', __('ui.fixed_assets'))

@section('content')
<x-ui.page-head :title="$asset->exists ? __('ui.edit').' — '.$asset->name : __('ui.register_asset')" :back="route('assets.index')" />

<x-form :action="$asset->exists ? route('assets.update', $asset) : route('assets.store')"
        :method="$asset->exists ? 'PUT' : 'POST'" :model="$asset" :cancel="route('assets.index')"
        :submit="$asset->exists ? null : __('ui.create')">
    <x-form.section :title="__('a7.asset_basics')" />
    <x-form.input name="name" :label="__('ui.name')" required maxlength="200" col="6" />
    <x-form.select name="asset_category_id" :label="__('ui.category')" :options="$categories" required col="3" />
    <x-form.select name="asset_location_id" :label="__('ui.location')" :options="$locations" col="3" />
    <x-form.select name="assigned_to" :label="__('ui.assigned_to')" :options="$staff" col="6" />
    <x-form.input name="supplier" :label="__('ui.supplier')" maxlength="200" col="6" />

    <x-form.section :title="__('a7.asset_value')" />
    <x-form.input name="purchase_date" :label="__('ui.purchase_date')" type="date" min="1990-01-01" :max="now()->toDateString()" required col="3" />
    <x-form.input name="purchase_cost" :label="__('ui.purchase_cost')" type="number" step="0.01" min="0" max="999999999.99" required col="3" />
    <x-form.input name="salvage_value" :label="__('ui.salvage_value')" type="number" step="0.01" min="0" max="999999999.99" col="3" :hint="__('a7.salvage_hint')" />
    <x-form.input name="useful_life_years" :label="__('ui.useful_life_years')" type="number" step="1" min="1" max="100" required col="3" />

    @if($asset->isDisposed())
        <x-form.section :title="__('ui.status')" :description="__('a7.disposed_status_locked')" />
    @else
        <x-form.select name="status" :label="__('ui.status')" :options="$statuses" :blank="false" required col="4" :hint="__('a7.dispose_via_action')" />
    @endif
    <x-form.textarea name="notes" :label="__('ui.notes')" maxlength="5000" />
</x-form>
@endsection
