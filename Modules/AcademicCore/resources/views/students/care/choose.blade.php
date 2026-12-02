@extends('layouts.admin')
@section('title', __('p9.title_'.$kind))

@section('content')
<x-ui.page-head :title="__('ui.add').' — '.__('p9.title_'.$kind)" :subtitle="__('p9.choose_student_first')" :back="$back" />

<x-form :action="route('academic.care.add', $kind)" method="GET" :cancel="$back" :submit="__('p9.continue')">
    @if(is_string($return) && $return !== '')
        <input type="hidden" name="return" value="{{ $return }}">
    @endif
    <x-form.field name="student_id" :label="__('ui.student')" required col="6">
        <div data-picker="students" data-picker-name="student_id" data-picker-value=""
             data-picker-placeholder="{{ __('p9.search_student_ph') }}"></div>
    </x-form.field>
</x-form>
@endsection
