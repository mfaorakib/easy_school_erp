@extends('layouts.admin')
@section('title', __('ui.testimonials'))

@php
    $ratingOptions = collect(range(5, 1))->mapWithKeys(fn ($r) => [$r => str_repeat('★', $r).' ('.$r.')'])->all();
@endphp

@section('content')
<x-ui.page-head :title="($testimonial->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.testimonials')" :back="route('builder.testimonials.index')" />

<x-form :action="$testimonial->exists ? route('builder.testimonials.update', $testimonial) : route('builder.testimonials.store')"
        :method="$testimonial->exists ? 'PUT' : 'POST'" :model="$testimonial" :cancel="route('builder.testimonials.index')" :files="true">
    <x-form.input name="name" :label="__('ui.name')" required maxlength="200" col="4" />
    <x-form.input name="designation" :label="__('a10.designation')" maxlength="255" col="4" />
    <x-form.input name="organization" :label="__('a10.organization')" maxlength="255" col="4" />

    <x-form.file name="photo" :label="__('a10.photo')" accept="image/png,image/jpeg,image/gif,image/webp" :hint="__('a10.image_hint')"
                 :current="$testimonial->photo_path ? \Modules\Builder\Services\BuilderService::media($testimonial->photo_path) : null" />
    @if($testimonial->photo_path)
        <x-form.checkbox name="remove_photo" :label="__('a10.remove_photo')" :checked="false" />
    @endif

    <x-form.textarea name="quote" :label="__('a10.quote')" required rows="4" maxlength="2000" :hint="__('a10.quote_hint')" />
    <x-form.select name="rating" :label="__('ui.rating')" required :blank="false" col="4"
                   :value="old('rating', $testimonial->rating ?? 5)"
                   :options="$ratingOptions" />
    <x-form.input name="position" type="number" :label="__('ui.position')" min="0" max="100000" step="1" :value="old('position', $testimonial->position ?? 0)" col="4" />
    <x-form.checkbox name="is_active" :label="__('ui.active')" col="4" :checked="$testimonial->exists ? $testimonial->is_active : true" />
</x-form>
@endsection
