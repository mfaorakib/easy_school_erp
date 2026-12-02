@extends('layouts.admin')
@section('title', __('ui.localization'))

@section('content')
<x-ui.page-head :title="__('ui.localization')" />

<x-form :action="route('settings.localization.update')" method="PUT" :model="(object) $s" :submit="__('ui.save_settings')">
    <x-form.select name="timezone" :label="__('ui.timezone')" :options="$timezones" required :blank="false" col="4" />
    <x-form.select name="date_format" :label="__('ui.date_format')" :options="$dateFormats" required :blank="false" col="4" />
    <x-form.select name="default_language" :label="__('ui.default_language')" :options="$locales" required :blank="false" col="4" />
    <x-form.checkbox-group name="weekend_days[]" :label="__('ui.weekend')" :options="$weekDays" :value="$s['weekend_days']"
                           :hint="__('a10.weekend_hint')" cols="4" />
</x-form>
@endsection
