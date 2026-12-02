@extends('guardianportal::layouts.portal')

@section('title', __('ui.instructions'))

@section('content')
    @use('Modules\GuardianPortal\Support\PortalFormat', 'F')

    <div style="max-width:560px;margin-inline:auto">
        <x-gp::page-header :title="__('ui.instructions')"/>

        <x-gp::card>
            <p>{{ __('ui.gp_payment_instructions', ['method' => $intent->method->name]) }}</p>

            <dl class="kv" style="margin:.8rem 0 1.2rem">
                <div class="kv-row"><dt>{{ __('ui.payment_method') }}</dt><dd>{{ $intent->method->name }}</dd></div>
                <div class="kv-row"><dt>{{ __('ui.name') }}</dt><dd>{{ $intent->assignment->master->type->name ?? '—' }}</dd></div>
                <div class="kv-row total"><dt>{{ __('ui.amount') }}</dt><dd class="num">{{ F::money($intent->amount) }}</dd></div>
            </dl>

            <form method="POST" action="{{ route('portal.pay.manual.submit', $intent->token) }}">
                @csrf
                @if($needsReference)
                    <x-gp::field name="reference" :label="__('ui.transaction_reference')" required maxlength="100" autocomplete="off"/>
                @endif

                <div class="form-actions">
                    <x-gp::button type="submit" icon="circle-check">{{ __('ui.submit') }}</x-gp::button>
                    <x-gp::button variant="ghost" :href="route('portal.dashboard')">{{ __('ui.cancel') }}</x-gp::button>
                </div>
            </form>
        </x-gp::card>
    </div>
@endsection
