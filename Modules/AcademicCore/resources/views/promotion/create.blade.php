@extends('layouts.admin')
@section('title', __('ui.promotion'))

@section('content')
<x-ui.page-head :title="__('ui.promotion')" :subtitle="$current ? __('a1.promo_current_session', ['name' => $current->title]) : null">
    <a href="{{ route('academic.promotion.history') }}" class="btn btn-ghost"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i>{{ __('a1.promotion_history') }}</a>
</x-ui.page-head>

{{-- Step 1: pick the current class/section to load its live students --}}
<div class="card">
    <h3 style="margin-top:0">1. {{ __('a1.promo_step_select') }}</h3>
    <form method="GET" action="{{ route('academic.promotion.create') }}" class="ui-filter" data-auto-submit>
        <x-form.select name="from_class" :options="$classes->pluck('name', 'id')->all()" :value="$fromClass" :placeholder="__('a1.from_class')" required />
        <x-form.select name="from_section" :options="$sections->pluck('name', 'id')->all()" :value="$fromSection" :placeholder="__('a1.from_section')" required />
        <button class="btn btn-sm" type="submit"><i class="fa-solid fa-users" aria-hidden="true"></i>{{ __('a1.load_students') }}</button>
    </form>
</div>

{{-- Step 2: choose target & promote (or graduate terminal-class finishers) --}}
@if($fromClass && $fromSection)
    @if($students->isEmpty())
        <div class="card"><div class="empty">{{ __('a1.no_live_students') }}</div></div>
    @else
    <x-form :action="route('academic.promotion.store')" :grid="false" :submit="__('a1.promote_selected')">
        <x-form.section :title="'2. '.__('a1.promo_step_target')" :description="__('a1.promo_rules_hint')" />

        <div class="es-form-grid">
            <x-form.select name="to_year_id" :label="__('a1.to_year')" required col="4"
                           :options="$years->mapWithKeys(fn ($y) => [$y->id => $y->title.($current && $y->id === $current->id ? ' ('.__('a1.current').')' : '')])->all()"
                           :value="$defaultYear" :placeholder="__('a1.choose_session')" />
            <x-form.select name="to_class_id" :label="__('a1.to_class')" required col="4" :options="$classes->pluck('name', 'id')->all()" :value="$defaultClass ?? $fromClass" />
            <x-form.select name="to_section_id" :label="__('a1.to_section')" required col="4" :options="$sections->pluck('name', 'id')->all()" :value="$defaultSection ?? $fromSection" />
            <x-form.checkbox name="include_failed" :label="__('a1.promote_failed_anyway')" :hint="__('a1.promote_failed_anyway_hint')" />
        </div>

        {{-- A grid of one checkbox per student: only students who PASSED start ticked. --}}
        <div data-bulk-scope="promotion" class="ui-table-wrap" style="margin-top:1rem">
            <table>
                <thead><tr>
                    <th class="col-check"><input type="checkbox" data-check-all aria-label="{{ __('kit.select_all') }}"></th>
                    <th class="col-fit col-sl">{{ __('kit.sl') }}</th>
                    <th>{{ __('a1.adm_no') }}</th>
                    <th>{{ __('ui.name') }}</th>
                    <th class="col-num">{{ __('ui.roll') }}</th>
                    <th>{{ __('a1.this_years_result') }}</th>
                </tr></thead>
                <tbody>
                @foreach($students as $student)
                    @php($o = $outcomes[$student->id] ?? ['status' => 'N', 'exam' => null])
                    <tr>
                        <td class="col-check"><input type="checkbox" name="student_ids[]" value="{{ $student->id }}" data-check-row aria-label="{{ $student->full_name }}" @checked(old('student_ids') ? in_array($student->id, (array) old('student_ids')) : $o['status'] === 'P')></td>
                        <td class="col-fit col-sl">{{ $loop->iteration }}</td>
                        <td>{{ $student->admission_no }}</td>
                        <td><div class="ui-cell-title">{{ $student->full_name }}</div></td>
                        <td class="col-num">{{ $student->liveRecord->first()?->roll_no ?? '—' }}</td>
                        <td>
                            @if($o['status'] === 'F')
                                <x-ui.badge tone="danger" :label="__('a1.failed')" title="{{ $o['exam'] }}" />
                            @elseif($o['status'] === 'P')
                                <x-ui.badge tone="success" :label="__('a1.passed')" title="{{ $o['exam'] }}" />
                            @else
                                <x-ui.badge tone="muted" :label="__('a1.no_result')" />
                            @endif
                            @if($o['exam'])<span class="ui-cell-sub">{{ $o['exam'] }}</span>@endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        @error('student_ids')<p class="es-error" role="alert">{{ $message }}</p>@enderror

        <x-slot:actions>
            {{-- The same checked students, posted to the graduation route instead (a terminal class leaves the roll). --}}
            <button type="submit" formaction="{{ route('academic.promotion.graduate') }}" class="btn btn-ghost"
                    data-confirm="{{ __('a1.graduate_confirm') }}" data-confirm-ok="{{ __('a1.graduate_selected') }}"><i class="fa-solid fa-graduation-cap" aria-hidden="true"></i>{{ __('a1.graduate_selected') }}</button>
        </x-slot:actions>
    </x-form>
    @endif
@endif
@endsection
