@extends('layouts.admin')
@section('title', __('ui.call_log'))

@section('content')
<x-ui.page-head :title="($log->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.call_log')" :back="route('frontoffice.callLogs.index')" />

<x-form :action="$log->exists ? route('frontoffice.callLogs.update', $log) : route('frontoffice.callLogs.store')"
        :method="$log->exists ? 'PUT' : 'POST'" :model="$log" :cancel="route('frontoffice.callLogs.index')">
    <x-form.input name="name" :label="__('ui.name')" required maxlength="255" col="6" />
    <x-form.input name="phone" :label="__('ui.mobile')" type="tel" required maxlength="40" col="6" />
    <x-form.radio name="call_type" :label="__('ui.call_type')" required col="6"
                  :options="['incoming' => __('ui.incoming'), 'outgoing' => __('ui.outgoing')]" />
    <x-form.input name="call_date" :label="__('ui.date')" type="date" required min="1990-01-02" max="{{ now()->toDateString() }}" col="3" />
    <x-form.input name="call_duration" :label="__('ui.duration')" type="number" min="0" max="1440" step="1" :suffix="__('a8.min')" col="3"
                  :value="old('call_duration', $log->durationMinutes() ?? preg_replace('/\D+.*$/', '', (string) $log->call_duration))" />
    <x-form.input name="next_follow_up_date" :label="__('ui.next_follow_up')" type="date" max="2099-12-31" col="6" />
    <x-form.textarea name="description" :label="__('ui.description')" rows="4" maxlength="5000" />
    <x-form.input name="note" :label="__('a8.note')" maxlength="255" />
</x-form>
@endsection
