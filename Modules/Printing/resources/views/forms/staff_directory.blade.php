@extends('layouts.admin')
@section('title', __('p2.staff_directory_title'))

@section('content')
<x-ui.page-head :title="__('p2.staff_directory_title')" :subtitle="__('p2.staff_directory_help')" :back="route('printing.index')" />

<x-form :action="route('printing.staff_directory.generate')" target="_blank" :submit="__('p2.generate_print')">
    <x-form.select name="department_id" :label="__('p2.department')" :options="$departments" :placeholder="__('p2.all_departments')" col="6" />
    <x-form.select name="designation_id" :label="__('p2.designation')" :options="$designations" :placeholder="__('p2.all_designations')" col="6" />

    <x-slot:actions>
        <button type="submit" class="btn btn-ghost" formaction="{{ route('printing.staff_directory.generate') }}?format=pdf"><i class="fa-solid fa-file-pdf" aria-hidden="true"></i>{{ __('p2.download_pdf') }}</button>
    </x-slot:actions>
</x-form>
@endsection
