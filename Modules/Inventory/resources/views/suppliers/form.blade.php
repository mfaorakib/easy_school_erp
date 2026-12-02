@extends('layouts.admin')
@section('title', __('ui.suppliers'))

@section('content')
<x-ui.page-head :title="($supplier->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.suppliers')" :back="route('inventory.suppliers.index')" />

<x-form :action="$supplier->exists ? route('inventory.suppliers.update', $supplier) : route('inventory.suppliers.store')"
        :method="$supplier->exists ? 'PUT' : 'POST'" :model="$supplier" :cancel="route('inventory.suppliers.index')">
    <x-form.input name="name" :label="__('ui.name')" required maxlength="150" col="6" />
    <x-form.input name="contact_person" :label="__('a7.contact_person')" maxlength="150" col="6" />
    <x-form.input name="phone" :label="__('ui.phone')" type="tel" maxlength="50" col="6" />
    <x-form.input name="email" :label="__('ui.email')" type="email" maxlength="150" col="6" />
    <x-form.textarea name="address" :label="__('ui.address')" maxlength="1000" />
    <x-form.checkbox name="is_active" :label="__('ui.active')" />
</x-form>
@endsection
