@extends('staffportal::layouts.portal')

@section('title', __('ui.resignation'))

@section('content')
    <x-gp::page-header :title="__('ui.submit_resignation')" :back="route('staffportal.resignation.index')" :back-label="__('ui.resignation')"/>

    <x-gp::card>
        <form method="POST" action="{{ route('staffportal.resignation.store') }}">
            @csrf

            <x-gp::field name="intended_last_day" type="date" :label="__('ui.intended_last_day')" required
                         min="{{ now()->addDay()->toDateString() }}" max="{{ now()->addYear()->toDateString() }}"/>
            <x-gp::field name="reason" type="textarea" :label="__('ui.reason')" maxlength="500" rows="4"/>

            <div class="form-actions">
                <x-gp::button type="submit" icon="paper-plane">{{ __('ui.submit_resignation') }}</x-gp::button>
                <x-gp::button :href="route('staffportal.resignation.index')" variant="ghost">{{ __('ui.cancel') }}</x-gp::button>
            </div>
        </form>
    </x-gp::card>
@endsection
