@extends('staffportal::layouts.portal')

@section('title', __('ui.salary_advance'))

@section('content')
    <x-gp::page-header :title="__('ui.request_advance')" :back="route('staffportal.advances.index')" :back-label="__('ui.salary_advance')"/>

    <x-gp::card>
        <form method="POST" action="{{ route('staffportal.advances.store') }}">
            @csrf

            <x-gp::field name="amount" type="number" :label="__('ui.amount')" required step="0.01" min="1" max="9999999.99" inputmode="decimal"/>
            <x-gp::field name="reason" type="textarea" :label="__('ui.reason')" maxlength="500" rows="4"/>

            <div class="form-actions">
                <x-gp::button type="submit" icon="paper-plane">{{ __('ui.request_advance') }}</x-gp::button>
                <x-gp::button :href="route('staffportal.advances.index')" variant="ghost">{{ __('ui.cancel') }}</x-gp::button>
            </div>
        </form>
    </x-gp::card>
@endsection
