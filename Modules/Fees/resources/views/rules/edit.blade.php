@extends('layouts.admin')
@section('title', __('p12.rules_title'))

@section('content')
<x-ui.page-head :title="__('p12.rules_title')" :subtitle="__('p12.rules_sub')" :back="route('fees.collect.index')" />

<x-form :action="route('fees.rules.update')" method="PUT" :cancel="route('fees.collect.index')" width="narrow">
    <x-form.section :title="__('p12.late_fines_section')" :description="__('p12.late_fines_section_hint')" />
    <x-form.checkbox name="auto_late_fine" :label="__('p12.auto_late_fine')" :hint="__('p12.auto_late_fine_hint')" :checked="$autoLateFine" />

    <div class="es-field col-12">
        <p class="es-hint">
            <i class="fa-solid {{ $autoLateFine ? 'fa-toggle-on' : 'fa-toggle-off' }}" aria-hidden="true"></i>
            {{ $autoLateFine ? __('p12.auto_late_fine_state_on') : __('p12.auto_late_fine_state_off') }}
        </p>
        @if($storedFines > 0)
            <p class="es-hint">{{ __('p12.stored_fines_note', ['n' => $storedFines]) }}</p>
        @endif
        <p class="es-hint">
            <a href="{{ route('fees.fines.index') }}"><i class="fa-solid fa-gavel" aria-hidden="true"></i> {{ __('p12.go_to_student_fines') }}</a>
        </p>
    </div>
</x-form>
@endsection
