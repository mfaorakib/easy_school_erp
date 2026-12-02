@extends('layouts.admin')
@section('title', __('ui.sliders'))

@section('content')
<x-ui.page-head :title="($slider->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.sliders')" :back="route('builder.sliders.index')" />

<x-form :action="$slider->exists ? route('builder.sliders.update', $slider) : route('builder.sliders.store')"
        :method="$slider->exists ? 'PUT' : 'POST'" :model="$slider" :cancel="route('builder.sliders.index')" :files="true">
    <x-form.input name="title" :label="__('a10.title')" maxlength="200" col="6" />
    <x-form.input name="subtitle" :label="__('a10.subtitle')" maxlength="255" col="6" />

    <x-form.file name="image" :label="__('ui.image')" accept="image/png,image/jpeg,image/gif,image/webp" :hint="__('a10.image_hint')"
                 :current="$slider->image_path ? \Modules\Builder\Services\BuilderService::media($slider->image_path) : null" />
    @if($slider->image_path)
        <x-form.checkbox name="remove_image" :label="__('a10.remove_image')" :checked="false" />
    @endif

    <x-form.input name="link_url" :label="__('a10.link_url')" maxlength="255" placeholder="/p/admissions or https://…" col="5" />
    <x-form.input name="link_label" :label="__('a10.link_label')" maxlength="120" col="4" />
    <x-form.input name="position" type="number" :label="__('ui.position')" min="0" max="100000" step="1" :value="old('position', $slider->position ?? 0)" col="3" />
    <x-form.checkbox name="is_active" :label="__('ui.active')" :hint="__('a10.slider_active_hint')" :checked="$slider->exists ? $slider->is_active : true" />
</x-form>
@endsection
