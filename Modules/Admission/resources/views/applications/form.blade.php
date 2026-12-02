@extends('layouts.admin')
@section('title', __('ui.admission_applications'))

@section('content')
<x-ui.page-head :title="__('ui.edit').' — '.$application->fullName()" :subtitle="$application->reference_no" :back="route('admission.admin.applications.show', $application)" />

<x-form :action="route('admission.admin.applications.update', $application)" method="PUT" :model="$application"
        :cancel="route('admission.admin.applications.show', $application)">
    <x-form.section :title="__('a1.applicant_details')" />
    <x-form.input name="first_name" :label="__('a1.first_name')" required maxlength="70" col="6" />
    <x-form.input name="last_name" :label="__('a1.last_name')" maxlength="70" col="6" />
    <x-form.radio name="gender_id" :label="__('a1.gender')" :options="$genders" col="6" />
    <x-form.input name="date_of_birth" type="date" :label="__('a1.date_of_birth')" :max="now()->subYears(\Modules\AcademicCore\Rules\RealisticBirthDate::MIN_AGE)->toDateString()" :min="now()->subYears(\Modules\AcademicCore\Rules\RealisticBirthDate::MAX_AGE)->toDateString()" col="6" />
    <x-form.select name="religion_id" :label="__('a1.religion')" :options="$religions" col="6" />
    <x-form.select name="blood_group_id" :label="__('a1.blood_group')" :options="$bloodGroups" col="6" />
    <x-form.input name="birth_registration_no" :label="__('a1.birth_registration_no')" maxlength="30" col="6" />
    <x-form.input name="previous_school" :label="__('ui.previous_school')" maxlength="150" col="6" />
    <x-form.select name="desired_class_id" :label="__('ui.desired_class')" :options="$classes" required col="6" />
    <x-form.select name="desired_section_id" :label="__('ui.desired_section')" :options="$sections" col="6" />
    <x-form.textarea name="present_address" :label="__('ui.present_address')" rows="2" maxlength="500" />

    <x-form.section :title="__('ui.guardian')" />
    <x-form.input name="guardian_name" :label="__('a1.guardian_name')" maxlength="120" col="6" />
    <x-form.input name="guardian_relation" :label="__('a1.relation')" maxlength="50" col="6" />
    <x-form.input name="guardian_mobile" type="tel" :label="__('a1.guardian_mobile')" maxlength="30" col="6" />
    <x-form.input name="guardian_email" type="email" :label="__('a1.guardian_email')" maxlength="120" col="6" />
</x-form>
@endsection
