@extends('layouts.admin')
@section('title', __('ui.fee_discounts'))

@section('content')
<x-ui.page-head :title="($discount->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.fee_discounts')" :back="route('fees.discounts.index')" />

<x-form :action="$discount->exists ? route('fees.discounts.update', $discount) : route('fees.discounts.store')"
        :method="$discount->exists ? 'PUT' : 'POST'" :model="$discount" :cancel="route('fees.discounts.index')">
    <x-form.input name="name" :label="__('ui.name')" required maxlength="150" col="6" />
    <x-form.input name="code" :label="__('a4.code')" maxlength="50" :hint="__('a4.discount_code_hint')" col="6" />
    <x-form.radio name="amount_type" :label="__('a4.type')" required col="6"
                  :options="['fixed' => __('a4.fixed'), 'percentage' => __('a4.percentage')]" />
    <x-form.input name="amount" type="number" :label="__('ui.amount')" required step="0.01" min="0.01" max="9999999.99"
                  :hint="__('a4.discount_amount_hint')" col="6" />
    <x-form.checkbox name="is_active" :label="__('ui.active')" :hint="__('a4.discount_active_hint')" :checked="$discount->is_active ?? true" />
</x-form>
@endsection
