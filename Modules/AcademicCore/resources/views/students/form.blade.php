@extends('layouts.admin')
@section('title', $student->exists ? __('a1.edit_student') : __('a1.new_admission'))

@php
    $editing = $student->exists;
    $guardian = $student->guardian;
    $liveRecord = $editing ? $student->liveRecord()->first() : null;
@endphp

@section('content')
<x-ui.page-head :title="$editing ? __('ui.edit').' — '.$student->full_name : __('a1.new_admission')"
                :back="$editing ? route('academic.students.show', $student) : route('academic.students.index')" />

<x-form :action="$editing ? route('academic.students.update', $student) : route('academic.students.store')"
        :method="$editing ? 'PUT' : 'POST'" :model="$student" :files="true" :cancel="route('academic.students.index')"
        :submit="$editing ? __('a1.save_changes') : __('a1.admit_student')">

    <x-form.section :title="__('ui.student')" :description="$editing ? __('a1.edit_student_hint') : null" />
    <x-form.input name="first_name" :label="__('a1.first_name')" required maxlength="70" col="6" />
    <x-form.input name="last_name" :label="__('a1.last_name')" maxlength="70" col="6" />
    <x-form.radio name="gender_id" :label="__('a1.gender')" :options="$genders" col="6" />
    <x-form.input name="date_of_birth" type="date" :label="__('a1.date_of_birth')" :max="now()->subYears(\Modules\AcademicCore\Rules\RealisticBirthDate::MIN_AGE)->toDateString()" :min="now()->subYears(\Modules\AcademicCore\Rules\RealisticBirthDate::MAX_AGE)->toDateString()" :hint="__('a1.dob_hint', ['min' => \Modules\AcademicCore\Rules\RealisticBirthDate::MIN_AGE, 'max' => \Modules\AcademicCore\Rules\RealisticBirthDate::MAX_AGE])" col="6" />
    <x-form.select name="religion_id" :label="__('a1.religion')" :options="$religions" col="6" />
    <x-form.select name="blood_group_id" :label="__('a1.blood_group')" :options="$bloodGroups" col="6" />
    <x-form.input name="birth_registration_no" :label="__('a1.birth_registration_no')" maxlength="30" col="6" />
    <x-form.input name="previous_school" :label="__('ui.previous_school')" maxlength="150" col="6" />
    <x-form.input name="email" type="email" :label="__('ui.email')" maxlength="120" col="6" />
    <x-form.input name="mobile" type="tel" :label="__('ui.mobile')" maxlength="30" col="6" />
    @unless($editing)
        <x-form.input name="admission_no" type="number" :label="__('a1.adm_no')" min="1" max="99999999" :value="old('admission_no', $nextAdmission)" col="6" />
    @endunless
    <x-form.input name="roll_no" type="number" :label="__('a1.roll_no')" min="1" :max="\Modules\AcademicCore\Services\EnrollmentService::MAX_ROLL" :value="old('roll_no', $liveRecord?->roll_no)" :disabled="$editing && ! $liveRecord"
                  :hint="$editing && ! $liveRecord ? __('a1.no_live_enrolment') : __('a1.roll_hint', ['max' => \Modules\AcademicCore\Services\EnrollmentService::MAX_ROLL])" col="6" />
    <x-form.file name="photo" :label="__('ui.photo')" accept="image/*" :hint="__('a1.photo_hint')"
                 :current="$editing && $student->photo ? \Modules\Documents\Services\DocumentService::media($student->photo) : null" />

    <x-form.section :title="__('a1.address')" />
    <x-form.textarea name="current_address" :label="__('a1.current_address')" rows="2" maxlength="500" col="6" />
    <x-form.textarea name="permanent_address" :label="__('a1.permanent_address')" rows="2" maxlength="500" col="6" />

    <x-form.section :title="__('a1.enrollment')" :description="$editing ? __('a1.class_via_promotion') : null" />
    @unless($editing)
        <x-form.select name="class_id" :label="__('ui.class')" :options="$classes" required col="6" />
        <x-form.select name="section_id" :label="__('ui.section')" :options="$sections" required col="6" />
    @endunless
    <x-form.select name="student_category_id" :label="__('a1.category')" :options="$categories" col="6"
                   :hint="empty($categories) ? __('a1.no_categories_yet') : null" />
    <x-form.select name="student_group_id" :label="__('ui.group')" :options="$groups" col="6"
                   :hint="empty($groups) ? __('a1.no_groups_yet') : null" />
    @if(empty($categories) || empty($groups))
        @can('academic.create')
            <p class="es-hint col-12">
                @if(empty($categories))<a href="{{ route('academic.student-categories.create') }}">{{ __('a1.add_category') }}</a>@endif
                @if(empty($groups))<a href="{{ route('academic.student-groups.create') }}">{{ __('a1.add_group') }}</a>@endif
            </p>
        @endcan
    @endif

    <x-form.section :title="__('ui.guardian')" :description="$editing ? __('a1.guardian_edit_hint') : __('a1.guardian_optional_hint')" />
    <x-form.input name="guardian_name" :label="__('a1.guardian_name')" maxlength="120" :value="old('guardian_name', $guardian?->guardian_name)" col="6" />
    <x-form.input name="guardian_mobile" type="tel" :label="__('a1.guardian_mobile')" maxlength="30" :value="old('guardian_mobile', $guardian?->guardian_mobile)" col="6" />
    <x-form.input name="guardian_email" type="email" :label="__('a1.guardian_email')" maxlength="120" :value="old('guardian_email', $guardian?->guardian_email)" col="6" />
    <x-form.input name="guardian_relation" :label="__('a1.relation')" maxlength="50" :value="old('guardian_relation', $guardian?->guardian_relation)" col="6" />
    <x-form.input name="father_name" :label="__('a1.father_name')" maxlength="120" :value="old('father_name', $guardian?->father_name)" col="6" />
    <x-form.input name="mother_name" :label="__('a1.mother_name')" maxlength="120" :value="old('mother_name', $guardian?->mother_name)" col="6" />
</x-form>
@endsection
