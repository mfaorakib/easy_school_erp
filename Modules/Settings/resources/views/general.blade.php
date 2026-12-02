@extends('layouts.admin')
@section('title', __('ui.general_settings'))

@section('content')
<x-ui.page-head :title="__('ui.general_settings').' — '.__('ui.settings')" />

<x-form :action="route('settings.general.update')" method="PUT" :model="(object) $s" :submit="__('ui.save_settings')">
    <x-form.section :title="__('a10.school_identity')" :description="__('a10.school_identity_hint')" />
    <x-form.input name="school_name" :label="__('ui.institution_name')" required maxlength="255" col="12" />
    <x-form.input name="address" :label="__('ui.address')" maxlength="255" col="12" />
    <x-form.input name="phone" type="tel" :label="__('ui.phone')" maxlength="60" col="6" />
    <x-form.input name="email" type="email" :label="__('ui.email')" maxlength="255" col="6" />

    <x-form.section :title="__('ui.currency')" :description="__('a10.currency_hint')" />
    <x-form.input name="currency_code" :label="__('ui.currency').' '.__('a10.code')" maxlength="3" placeholder="BDT" col="6" :hint="__('a10.currency_code_hint')" />
    <x-form.input name="currency_symbol" :label="__('ui.currency').' '.__('a10.symbol')" maxlength="10" placeholder="৳" col="6" />
</x-form>
@endsection
