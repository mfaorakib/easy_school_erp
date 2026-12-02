@extends('layouts.admin')
@section('title', __('p2.teacher_routine_title'))

@section('content')
<x-ui.page-head :title="__('p2.teacher_routine_title')" :subtitle="__('p2.teacher_routine_help')" :back="route('printing.index')" />

<x-form :action="route('printing.teacher_routine.generate')" target="_blank" :submit="__('p2.generate_print')">
    <x-form.select name="staff_id" :label="__('p2.teacher')" :options="$teachers" col="6" />
    <x-form.checkbox name="all_teachers" :label="__('p2.all_teachers')" :hint="__('p2.all_teachers_hint', ['n' => \Modules\Printing\Services\SheetService::CAP])" col="6" />

    <x-slot:actions>
        <button type="submit" class="btn btn-ghost" formaction="{{ route('printing.teacher_routine.generate') }}?format=pdf"><i class="fa-solid fa-file-pdf" aria-hidden="true"></i>{{ __('p2.download_pdf') }}</button>
    </x-slot:actions>
</x-form>
@endsection
