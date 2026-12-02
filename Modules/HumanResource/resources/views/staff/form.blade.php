@extends('layouts.admin')
@section('title', $staff->exists ? __('ui.edit').' '.__('ui.staff') : __('ui.add').' '.__('ui.staff'))

@section('content')
<x-ui.page-head :title="($staff->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.staff')" :back="route('hr.staff.index')" />

<x-form :action="$staff->exists ? route('hr.staff.update', $staff) : route('hr.staff.store')"
        :method="$staff->exists ? 'PUT' : 'POST'" :model="$staff" :cancel="route('hr.staff.index')" :files="true">

    <x-form.section :title="__('a2.profile')" />
    <x-form.input name="first_name" :label="__('a2.first_name')" required maxlength="100" col="6" />
    <x-form.input name="last_name" :label="__('a2.last_name')" maxlength="100" col="6" />
    <x-form.select name="role" :label="__('a2.role')" :options="$roles" :value="$currentRole" required col="4" />
    <x-form.select name="gender_id" :label="__('a2.gender')" :options="$genders" col="4" />
    <x-form.file name="photo" :label="__('ui.photo')" accept="image/*" :current="$staff->photoUrl()" :hint="__('a2.photo_hint')" col="4" />
    <x-form.select name="designation_id" :label="__('a2.designation')" :options="$designations" col="6" />
    <x-form.select name="department_id" :label="__('a2.department')" :options="$departments" col="6" />

    <x-form.section :title="__('a2.contact_employment')" />
    <x-form.input name="mobile" :label="__('ui.mobile')" maxlength="30" inputmode="tel" col="6" />
    <x-form.input name="email" type="email" :label="__('ui.email')" maxlength="120" col="6" />
    <x-form.input type="date" name="date_of_birth" :label="__('a2.date_of_birth')" min="1900-01-01" :max="date('Y-m-d')" col="4" />
    <x-form.input type="date" name="date_of_joining" :label="__('a2.date_of_joining')" min="1900-01-01" :max="date('Y-m-d')" col="4" />
    <x-form.input type="date" name="leaving_date" :label="__('a2.leaving_date')" min="1900-01-01" :max="now()->addYear()->toDateString()"
                  :hint="__('a2.leaving_date_hint')" col="4" />
    <x-form.input name="qualification" :label="__('a2.qualification')" maxlength="200" col="6" />
    <x-form.input type="number" name="basic_salary" :label="__('ui.basic_salary')" step="0.01" min="0" max="9999999.99" col="6" />
    <x-form.textarea name="current_address" :label="__('ui.address')" maxlength="500" rows="2" />
    <x-form.checkbox name="is_active" :label="__('ui.active')" :hint="__('a2.staff_active_hint')" :checked="$staff->exists ? $staff->is_active : true" />

    <x-form.section :title="__('a2.bank_details')" />
    <x-form.input name="bank_name" :label="__('ui.bank_name')" maxlength="150" col="4" />
    <x-form.input name="bank_account_no" :label="__('ui.bank_account_no')" maxlength="60" col="4" />
    <x-form.input name="bank_branch" :label="__('ui.bank_branch')" maxlength="150" col="4" />

    @unless($staff->exists)
        <p class="es-hint" style="grid-column:1/-1">{!! __('a2.default_password_note') !!}</p>
    @endunless
</x-form>
@endsection
