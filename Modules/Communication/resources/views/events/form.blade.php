@extends('layouts.admin')
@section('title', __('ui.events'))

@section('content')
<x-ui.page-head :title="($event->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.events')" :back="route('communication.events.index')" />

<x-form :action="$event->exists ? route('communication.events.update', $event) : route('communication.events.store')"
        :method="$event->exists ? 'PUT' : 'POST'" :model="$event" :cancel="route('communication.events.index')">
    <x-form.input name="title" :label="__('a9.title')" required maxlength="200" col="6" />
    <x-form.input name="location" :label="__('ui.location')" maxlength="150" col="6" />
    <x-form.input type="date" name="start_date" :label="__('a9.start_date')" required min="2000-01-01" max="2100-12-31" col="6" />
    <x-form.input type="date" name="end_date" :label="__('a9.end_date')" min="2000-01-01" max="2100-12-31" col="6" />
    <x-form.textarea name="description" :label="__('ui.description')" rows="4" maxlength="5000" />
</x-form>
@endsection
