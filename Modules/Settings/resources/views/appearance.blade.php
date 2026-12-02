@extends('layouts.admin')
@section('title', __('ui.appearance'))

@section('content')
<x-ui.page-head :title="__('ui.appearance')" />

<x-form :action="route('settings.appearance.update')" method="PUT" :model="(object) $s" :submit="__('ui.save_settings')">
    <x-form.input name="admin_primary_color" type="color" :label="__('a10.primary_colour')" required col="4" />
    <x-form.radio name="admin_theme" :label="__('a10.theme')" :options="['light' => __('a10.theme_light'), 'dark' => __('a10.theme_dark')]" required col="8" />
</x-form>
@endsection
