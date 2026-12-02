@extends('staffportal::layouts.portal')

@section('title', __('ui.dashboard'))

@section('content')
    <div class="greeting">
        <small>{{ __('ui.welcome') }}</small>
        <h1>{{ $staff->displayName() }}</h1>
    </div>

    @if($hasPendingResignation || $hasPendingAdvance)
        <x-gp::card :title="__('a2.waiting_for_review')">
            <div class="list">
                @if($hasPendingResignation)
                    <a href="{{ route('staffportal.resignation.index') }}" class="row-link">
                        <span>{{ __('ui.resignation') }} · {{ __('ui.pending') }}</span><i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
                    </a>
                @endif
                @if($hasPendingAdvance)
                    <a href="{{ route('staffportal.advances.index') }}" class="row-link">
                        <span>{{ __('ui.salary_advance') }} · {{ __('ui.pending') }}</span><i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
                    </a>
                @endif
            </div>
        </x-gp::card>
    @endif

    <div class="grid-stats">
        <x-gp::stat :label="__('ui.my_payslips')" icon="money-check-dollar" tone="success"
                    :href="route('staffportal.payslips.index')"
                    :value="$latestPayslip ? number_format((float) $latestPayslip->net_pay, 2) : '—'"
                    :hint="$latestPayslip ? __('ui.period').': '.$latestPayslip->period.' · '.($latestPayslip->isPaid() ? __('ui.paid') : __('ui.generated')) : __('ui.no_records')"/>
        <x-gp::stat :label="__('ui.my_attendance')" icon="calendar-check" tone="info"
                    :href="route('staffportal.attendance.index')"
                    :value="$attendanceCount" :hint="__('ui.this_month')"/>
    </div>

    <div class="section-title"><span>{{ __('a2.quick_links') }}</span></div>
    <div class="grid-tiles">
        <x-gp::tile :href="route('staffportal.payslips.index')" icon="money-check-dollar" :label="__('ui.payslips')" tone="success"/>
        <x-gp::tile :href="route('staffportal.attendance.index')" icon="calendar-check" :label="__('ui.attendance')" tone="info"/>
        <x-gp::tile :href="route('staffportal.advances.index')" icon="hand-holding-dollar" :label="__('ui.salary_advance')" tone="warning"/>
        <x-gp::tile :href="route('staffportal.resignation.index')" icon="person-walking-arrow-right" :label="__('ui.resignation')" tone="danger"/>
        @can('leave.view')
            <x-gp::tile :href="route('leave.applications.index')" icon="umbrella-beach" :label="__('ui.leave_applications')"/>
        @endcan
        <x-gp::tile :href="route('profile.edit')" icon="circle-user" :label="__('ui.my_profile')"/>
    </div>
@endsection
