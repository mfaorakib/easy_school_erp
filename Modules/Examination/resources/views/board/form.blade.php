@extends('layouts.admin')
@section('title', __('ui.board_candidates'))

@section('content')
@php($back = route('exam.board.index', ['exam_type' => $registration->exam_type, 'exam_year' => $registration->exam_year]))
<x-ui.page-head :title="__('ui.edit').' — '.($registration->student?->full_name ?? '#'.$registration->id)"
                :subtitle="$registration->exam_type.' '.$registration->exam_year" :back="$back" />

<x-form :action="route('exam.board.update', $registration)" method="PUT" :model="$registration" :cancel="$back">
    <x-form.input name="registration_no" :label="__('ui.board_registration_no')" maxlength="40" col="6" />
    <x-form.input name="board_roll" :label="__('ui.board_roll')" maxlength="40" col="6" />
    <x-form.input name="group_name" :label="__('ui.board_group')" maxlength="40" col="6" />
    <x-form.input name="session" :label="__('ui.board_session')" maxlength="20" col="6" />
    <x-form.select name="board" :label="__('ui.board')" :options="collect($boards)->mapWithKeys(fn ($b) => [$b => __('ui.board_'.$b)])->all()" col="6" />
    <x-form.select name="status" :label="__('ui.status')" :options="collect($statuses)->mapWithKeys(fn ($s) => [$s => ucfirst($s)])->all()" :blank="false" required col="6" />
    <x-form.input name="centre_name" :label="__('ui.centre_name')" maxlength="150" col="6" />
    <x-form.input name="centre_code" :label="__('ui.centre_code')" maxlength="20" col="6" />
    <x-form.textarea name="note" :label="__('a5.note')" maxlength="500" />
</x-form>
@endsection
