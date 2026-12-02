@extends('layouts.admin')
@section('title', __('ui.alumni'))

@section('content')
<x-ui.page-head :title="$alumnus->exists ? __('ui.edit').' — '.$alumnus->name : __('ui.register_alumni')" :back="route('alumni.index')" />

<x-form :action="$alumnus->exists ? route('alumni.update', $alumnus) : route('alumni.store')"
        :method="$alumnus->exists ? 'PUT' : 'POST'" :model="$alumnus" :cancel="route('alumni.index')">
    <x-form.field name="student_id" :label="__('ui.student')" col="6">
        <div data-picker="students" data-picker-name="student_id"
             data-picker-placeholder="{{ __('a1.search_student_ph') }}"
             data-picker-value="{{ old('student_id', $alumnus->student_id) }}"
             data-picker-label="{{ $alumnus->student ? $alumnus->student->full_name.' ('.$alumnus->student->admission_no.')' : '' }}"></div>
    </x-form.field>
    <x-form.input name="name" :label="__('ui.name')" required maxlength="200" col="6" />
    <x-form.input name="email" type="email" :label="__('ui.email')" maxlength="200" col="6" />
    <x-form.input name="phone" type="tel" :label="__('ui.phone')" maxlength="30" col="6" />
    <x-form.input name="passing_year" type="number" :label="__('ui.passing_year')" required min="1950" :max="date('Y') + 1" :value="old('passing_year', $alumnus->passing_year ?? date('Y'))" col="4" />
    <x-form.input name="last_class" :label="__('ui.last_class')" maxlength="100" col="4" />
    <x-form.input name="current_occupation" :label="__('ui.current_occupation')" maxlength="150" col="4" />
    <x-form.input name="current_organization" :label="__('ui.current_organization')" maxlength="150" col="6" />
    <x-form.input name="facebook_url" type="url" label="Facebook" maxlength="255" placeholder="https://facebook.com/..." col="6" />
    <x-form.input name="linkedin_url" type="url" label="LinkedIn" maxlength="255" placeholder="https://linkedin.com/in/..." col="6" />
    <x-form.textarea name="address" :label="__('ui.address')" rows="2" maxlength="1000" />
    <x-form.textarea name="bio" :label="__('ui.bio')" rows="3" maxlength="2000" />
    <x-form.checkbox name="is_active" :label="__('ui.active')" :checked="$alumnus->exists ? $alumnus->is_active : true" />
</x-form>
@endsection
