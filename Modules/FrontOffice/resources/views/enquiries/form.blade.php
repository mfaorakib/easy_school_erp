@extends('layouts.admin')
@section('title', __('ui.enquiries'))

@section('content')
<x-ui.page-head :title="($enquiry->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.enquiries')" :back="route('frontoffice.enquiries.index')" />

<x-form :action="$enquiry->exists ? route('frontoffice.enquiries.update', $enquiry) : route('frontoffice.enquiries.store')"
        :method="$enquiry->exists ? 'PUT' : 'POST'" :model="$enquiry" :cancel="route('frontoffice.enquiries.index')">
    <x-form.input name="name" :label="__('ui.name')" required maxlength="255" col="6" />
    <x-form.input name="phone" :label="__('ui.mobile')" type="tel" maxlength="40" col="3" />
    <x-form.input name="email" :label="__('ui.email')" type="email" maxlength="255" col="3" />
    <x-form.input name="address" :label="__('ui.address')" maxlength="255" col="6" />
    <x-form.select name="class_id" :label="__('ui.class')" :options="$classes" col="3" />
    <x-form.input name="no_of_child" :label="__('a8.no_of_children')" type="number" min="1" max="50" step="1" col="3" />
    <x-form.input name="source" :label="__('ui.source')" maxlength="255" col="4" />
    <x-form.input name="enquiry_date" :label="__('a8.enquiry_date')" type="date" required min="1990-01-02" max="{{ now()->toDateString() }}" col="4" />
    <x-form.input name="next_follow_up_date" :label="__('ui.next_follow_up')" type="date" max="2099-12-31" col="4" />
    <x-form.select name="assigned_to" :label="__('ui.assigned_to')" :options="$staff" col="6" />
    <x-form.radio name="status" :label="__('ui.status')" required col="6"
                  :options="['active' => __('ui.active_lead'), 'won' => __('ui.won'), 'lost' => __('ui.lost')]" />
    <x-form.textarea name="description" :label="__('ui.description')" rows="4" maxlength="5000" />
    <x-form.input name="note" :label="__('a8.note')" maxlength="255" />
</x-form>
@endsection
