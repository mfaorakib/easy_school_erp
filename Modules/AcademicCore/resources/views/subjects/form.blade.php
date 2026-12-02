@extends('layouts.admin')
@section('title', __('ui.subjects'))

@section('content')
<x-ui.page-head :title="$subject->exists ? __('ui.edit').' — '.$subject->name : __('a1.add_subject')" :back="route('academic.subjects.index')" />

<x-form :action="$subject->exists ? route('academic.subjects.update', $subject) : route('academic.subjects.store')"
        :method="$subject->exists ? 'PUT' : 'POST'" :model="$subject" :cancel="route('academic.subjects.index')">
    <x-form.input name="name" :label="__('a1.subject_name')" required maxlength="150" col="6" />
    <x-form.input name="code" :label="__('a1.code')" maxlength="50" col="3" />
    <x-form.input name="pass_mark" type="number" :label="__('ui.pass_mark')" min="0" max="100" step="0.01" col="3" />
    <x-form.radio name="type" :label="__('ui.type')" required :value="old('type', $subject->type ?? 'theory')"
                  :options="['theory' => __('ui.theory'), 'practical' => __('ui.practical')]" col="6" />
    {{-- Separate from Type: a subject can be examined as theory AND practical (Physics 75 + 25),
         which the either/or type cannot express. The exam schedule reads this flag. --}}
    <x-form.checkbox name="has_practical" :label="__('ui.has_practical')" :hint="__('a1.has_practical_hint')" col="6" />
    <x-form.checkbox name="is_active" :label="__('ui.active')" :checked="$subject->exists ? $subject->is_active : true" />
</x-form>
@endsection
