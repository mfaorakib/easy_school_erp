@extends('layouts.admin')
@section('title', __('p2.roster_title'))

@section('content')
<x-ui.page-head :title="__('p2.roster_title')" :subtitle="__('p2.roster_help')" :back="route('printing.index')" />

<x-form :action="route('printing.roster.generate')" target="_blank" :submit="__('p2.generate_print')">
    <x-form.select name="class_id" :label="__('p2.class')" :options="$classes" required col="4" />
    <x-form.select name="section_id" :label="__('p2.section')" :options="$sections" col="4" />
    <x-form.checkbox name="all_sections" :label="__('p2.all_sections')" :hint="__('p2.all_sections_hint')" col="4" />
    <x-form.checkbox-group name="columns[]" :label="__('p2.columns')" :hint="__('p2.columns_hint')" :options="$columns" :value="$defaultColumns" required cols="3" />

    <x-slot:actions>
        <button type="submit" class="btn btn-ghost" formaction="{{ route('printing.roster.generate') }}?format=pdf"><i class="fa-solid fa-file-pdf" aria-hidden="true"></i>{{ __('p2.download_pdf') }}</button>
    </x-slot:actions>
</x-form>
@endsection
