@extends('layouts.admin')
@section('title', __('ui.account_heads'))

@section('content')
<x-ui.page-head :title="($head->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.account_heads')" :back="route('accounting.heads.index')" />

<x-form :action="$head->exists ? route('accounting.heads.update', $head) : route('accounting.heads.store')"
        :method="$head->exists ? 'PUT' : 'POST'" :model="$head" :cancel="route('accounting.heads.index')">
    <x-form.input name="name" :label="__('ui.name')" required maxlength="200" col="6" />
    <x-form.radio name="type" :label="__('a3.type')" required col="6"
                  :options="['income' => __('ui.income'), 'expense' => __('ui.expense')]"
                  :value="$head->type ?? 'income'" />
    <x-form.textarea name="description" :label="__('ui.description')" maxlength="1000" />
    <x-form.checkbox name="is_active" :label="__('ui.active')" :hint="__('a3.head_active_hint')" :checked="$head->exists ? $head->is_active : true" />
</x-form>
@endsection
