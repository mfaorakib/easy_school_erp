@extends('layouts.admin')
@section('title', __('ui.visitors'))

@section('content')
<x-ui.page-head :title="($visitor->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.visitors')" :back="route('frontoffice.visitors.index')" />

<x-form :action="$visitor->exists ? route('frontoffice.visitors.update', $visitor) : route('frontoffice.visitors.store')"
        :method="$visitor->exists ? 'PUT' : 'POST'" :model="$visitor" :cancel="route('frontoffice.visitors.index')">
    <x-form.input name="name" :label="__('ui.name')" required maxlength="255" col="6" />
    <x-form.input name="phone" :label="__('ui.mobile')" type="tel" maxlength="40" col="6" />
    <x-form.input name="purpose" :label="__('ui.purpose')" maxlength="255" col="6" />
    <x-form.input name="to_meet" :label="__('ui.to_meet')" maxlength="255" col="6" />
    <x-form.input name="id_card" :label="__('a8.id_card')" maxlength="100" col="6" />
    <x-form.input name="no_of_person" :label="__('a8.no_of_persons')" type="number" min="1" max="1000" step="1" col="6" />
    <x-form.input name="visit_date" :label="__('ui.visit_date')" type="date" required min="1990-01-02" max="{{ now()->toDateString() }}" col="4" />
    <x-form.input name="in_time" :label="__('a8.in_time')" type="time" col="4" />
    <x-form.input name="out_time" :label="__('a8.out_time')" type="time" col="4" />
    <x-form.input name="note" :label="__('a8.note')" maxlength="255" />
</x-form>
@endsection
