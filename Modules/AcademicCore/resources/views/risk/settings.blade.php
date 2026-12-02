@extends('layouts.admin')
@section('title', __('p10.thresholds'))

@section('content')
<x-ui.page-head :title="__('p10.thresholds')" :subtitle="__('p10.thresholds_hint')" :back="route('academic.risk.index')" />

@can('settings.manage')
<x-form :action="route('academic.risk.settings.update')" method="PUT" :model="(object) $values" :cancel="route('academic.risk.index')" :submit="__('ui.save_settings')">
    <x-form.section :title="__('p10.sec_attendance')" :description="__('p10.sec_attendance_hint')" />
    <x-form.input type="number" name="attendance_below" :label="__('p10.f_attendance_below')" :hint="__('p10.h_attendance_below')" min="1" max="100" step="0.1" required suffix="%" col="3" />
    <x-form.input type="number" name="attendance_critical_below" :label="__('p10.f_attendance_critical_below')" :hint="__('p10.h_critical_below')" min="0" max="100" step="0.1" required suffix="%" col="3" />
    <x-form.input type="number" name="attendance_days" :label="__('p10.f_attendance_days')" :hint="__('p10.h_attendance_days')" min="5" max="200" step="1" required col="3" />
    <x-form.input type="number" name="attendance_min_days" :label="__('p10.f_attendance_min_days')" :hint="__('p10.h_attendance_min_days')" min="1" max="100" step="1" required col="3" />
    <x-form.input type="number" name="absent_streak" :label="__('p10.f_absent_streak')" :hint="__('p10.h_absent_streak')" min="2" max="60" step="1" required col="3" />
    <x-form.input type="number" name="absent_streak_critical" :label="__('p10.f_absent_streak_critical')" :hint="__('p10.h_critical_above')" min="2" max="60" step="1" required col="3" />
    <x-form.input type="number" name="late_count" :label="__('p10.f_late_count')" :hint="__('p10.h_late_count')" min="2" max="60" step="1" required col="3" />

    <x-form.section :title="__('p10.sec_fees')" :description="__('p10.sec_fees_hint')" />
    <x-form.input type="number" name="fee_due_above" :label="__('p10.f_fee_due_above')" :hint="__('p10.h_fee_due_above')" min="0" max="9999999" step="0.01" required col="3" />
    <x-form.input type="number" name="fee_due_critical_above" :label="__('p10.f_fee_due_critical_above')" :hint="__('p10.h_critical_above')" min="0" max="9999999" step="0.01" required col="3" />
    <x-form.input type="number" name="fee_overdue_days" :label="__('p10.f_fee_overdue_days')" :hint="__('p10.h_fee_overdue_days')" min="1" max="730" step="1" required col="3" />
    <x-form.input type="number" name="fee_overdue_critical_days" :label="__('p10.f_fee_overdue_critical_days')" :hint="__('p10.h_critical_above')" min="1" max="730" step="1" required col="3" />

    <x-form.section :title="__('p10.sec_exams')" :description="__('p10.sec_exams_hint')" />
    <x-form.input type="number" name="failed_subjects" :label="__('p10.f_failed_subjects')" :hint="__('p10.h_failed_subjects')" min="1" max="30" step="1" required col="3" />
    <x-form.input type="number" name="failed_subjects_critical" :label="__('p10.f_failed_subjects_critical')" :hint="__('p10.h_critical_above')" min="1" max="30" step="1" required col="3" />

    <x-form.section :title="__('p10.sec_behaviour')" :description="__('p10.sec_behaviour_hint')" />
    <x-form.input type="number" name="behaviour_points" :label="__('p10.f_behaviour_points')" :hint="__('p10.h_behaviour_points')" min="0.5" max="9999" step="0.5" required col="3" />
    <x-form.input type="number" name="behaviour_critical_points" :label="__('p10.f_behaviour_critical_points')" :hint="__('p10.h_critical_above')" min="0.5" max="9999" step="0.5" required col="3" />
    <x-form.input type="number" name="behaviour_days" :label="__('p10.f_behaviour_days')" :hint="__('p10.h_behaviour_days')" min="7" max="730" step="1" required col="3" />
</x-form>

<form method="POST" action="{{ route('academic.risk.settings.reset') }}" style="margin-top:1rem"
      data-confirm="{{ __('p10.confirm_reset') }}" data-confirm-tone="neutral" data-confirm-ok="{{ __('p10.reset_defaults') }}">
    @csrf
    <button type="submit" class="btn btn-ghost"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i>{{ __('p10.reset_defaults') }}</button>
</form>
@else
<div class="card">
    <dl class="ui-dl">
        @foreach($values as $name => $value)
            <div><dt>{{ __('p10.f_'.$name) }}</dt><dd>{{ $value }}</dd></div>
        @endforeach
    </dl>
</div>
@endcan

<div class="card" style="margin-top:1rem">
    <p class="ui-cell-sub" style="margin:0">{{ __('p10.thresholds_rules') }}</p>
</div>
@endsection
