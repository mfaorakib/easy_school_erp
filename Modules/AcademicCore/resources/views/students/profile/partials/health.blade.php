{{--
    Student profile > Health. Takes $student. Health profile card (blood group, allergies in red, conditions ...),
    growth chart + measurements, vaccinations and nurse visits. Renders nothing without studentcare.view.
--}}
@php $access = \Modules\AcademicCore\Support\CareAccess::class; @endphp
@if($access::view())
@php
    $h = app(\Modules\AcademicCore\Services\StudentCareService::class)->healthPanel($student);
    $profile = $h['profile'];
    $here = request()->getRequestUri();
    $canProfile = $access::can($profile ? 'edit' : 'create', 'health');
    $allergies = $profile?->allergyList() ?? [];
    $fmt = fn ($v) => rtrim(rtrim(number_format((float) $v, 1), '0'), '.');
@endphp
<div class="card" id="care-health">
    <div class="ui-table-title">
        <h2><i class="fa-solid fa-heart-pulse" aria-hidden="true"></i> {{ __('p9.health_profile') }}</h2>
        <span style="display:flex;gap:.5rem;flex-wrap:wrap">
            @if($canProfile)
                <a href="{{ route('academic.students.care.health.edit', [$student, 'return' => $here]) }}" class="btn btn-sm"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ $profile ? __('ui.edit') : __('ui.add') }}</a>
            @endif
        </span>
    </div>

    @if(! $profile && ! $h['bloodGroup'])
        <x-ui.empty :text="__('p9.no_health_profile_yet')" />
    @else
        <dl class="ui-dl">
            <div><dt>{{ __('p9.f_blood_group') }}</dt><dd>@if($h['bloodGroup'])<x-ui.badge tone="info" :label="$h['bloodGroup']" />@else — @endif</dd></div>
            <div class="is-wide">
                <dt>{{ __('p9.f_allergies') }}</dt>
                <dd>
                    @forelse($allergies as $a)<x-ui.badge tone="danger" :label="$a" />@empty<span class="ui-cell-sub">{{ __('p9.no_allergies_recorded') }}</span>@endforelse
                </dd>
            </div>
            <div><dt>{{ __('p9.f_chronic_conditions') }}</dt><dd>{{ $profile?->chronic_conditions ?: '—' }}</dd></div>
            <div><dt>{{ __('p9.f_current_medications') }}</dt><dd>{{ $profile?->current_medications ?: '—' }}</dd></div>
            <div><dt>{{ __('p9.f_disabilities') }}</dt><dd>{{ $profile?->disabilities ?: '—' }}</dd></div>
            <div><dt>{{ __('p9.f_doctor_name') }}</dt><dd>{{ $profile?->doctor_name ?: '—' }}@if($profile?->doctor_phone)<div class="ui-cell-sub">{{ $profile->doctor_phone }}</div>@endif</dd></div>
            <div><dt>{{ __('p9.f_insurance_provider') }}</dt><dd>{{ $profile?->insurance_provider ?: '—' }}@if($profile?->insurance_policy_no)<div class="ui-cell-sub">{{ $profile->insurance_policy_no }}</div>@endif</dd></div>
            @if($profile?->notes)<div class="is-wide"><dt>{{ __('ui.notes') }}</dt><dd>{{ $profile->notes }}</dd></div>@endif
        </dl>
    @endif
</div>

{{-- Growth --}}
<x-ui.table :title="__('p9.growth')" :empty="__('p9.no_measurements_yet')">
    <x-slot:toolbar>
        @if($access::can('create', 'measurements'))
            <a href="{{ route('academic.students.care.measurements.create', [$student, 'return' => $here]) }}" class="btn btn-sm"><i class="fa-solid fa-plus" aria-hidden="true"></i>{{ __('ui.add') }}</a>
        @endif
        @if($h['measurementsTotal'] > 0)
            <a href="{{ route('academic.care.measurements.index', ['student_id' => $student->id]) }}" class="btn btn-sm btn-ghost">{{ __('p9.view_all', ['n' => $h['measurementsTotal']]) }}</a>
        @endif
    </x-slot:toolbar>
    <x-slot:head>
        <th>{{ __('p9.f_measured_on') }}</th>
        <th class="col-num">{{ __('p9.f_height_cm') }}</th>
        <th class="col-num">{{ __('p9.f_weight_kg') }}</th>
        <th class="col-num">{{ __('p9.bmi') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>
    @foreach($h['measurements'] as $r)
        <x-ui.tr :loop="$loop" :row="$r">
            <td>{{ $r->measured_on?->format('d M Y') }}</td>
            <td class="col-num">{{ $r->height_cm !== null ? $fmt($r->height_cm) : '—' }}</td>
            <td class="col-num">{{ $r->weight_kg !== null ? $fmt($r->weight_kg) : '—' }}</td>
            <td class="col-num">{{ $r->bmi ?? '—' }}</td>
            <td class="ui-actions-cell">@include('academiccore::students.care.lists._actions', ['r' => $r, 'kind' => 'measurements'])</td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@if($h['growth']->count() >= 2)
    <div class="card" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:1rem">
        @include('academiccore::students.care._spark', ['title' => __('p9.f_weight_kg'), 'values' => $h['growth']->pluck('weight_kg')->filter(fn ($v) => $v !== null)->map(fn ($v) => (float) $v)->values()->all(), 'labels' => $h['growth']->filter(fn ($m) => $m->weight_kg !== null)->map(fn ($m) => $m->measured_on?->format('d M Y'))->values()->all()])
        @include('academiccore::students.care._spark', ['title' => __('p9.f_height_cm'), 'values' => $h['growth']->pluck('height_cm')->filter(fn ($v) => $v !== null)->map(fn ($v) => (float) $v)->values()->all(), 'labels' => $h['growth']->filter(fn ($m) => $m->height_cm !== null)->map(fn ($m) => $m->measured_on?->format('d M Y'))->values()->all()])
    </div>
@endif

{{-- Vaccinations --}}
<x-ui.table :title="__('p9.title_vaccinations')" :empty="__('p9.no_vaccinations_yet')">
    <x-slot:toolbar>
        @if($access::can('create', 'vaccinations'))
            <a href="{{ route('academic.students.care.vaccinations.create', [$student, 'return' => $here]) }}" class="btn btn-sm"><i class="fa-solid fa-plus" aria-hidden="true"></i>{{ __('ui.add') }}</a>
        @endif
        @if($h['vaccinationsTotal'] > 0)
            <a href="{{ route('academic.care.vaccinations.index', ['student_id' => $student->id]) }}" class="btn btn-sm btn-ghost">{{ __('p9.view_all', ['n' => $h['vaccinationsTotal']]) }}</a>
        @endif
    </x-slot:toolbar>
    <x-slot:head>
        <th>{{ __('p9.f_given_on') }}</th>
        <th>{{ __('p9.f_vaccine') }}</th>
        <th class="col-num">{{ __('p9.f_dose_no') }}</th>
        <th>{{ __('p9.f_next_due_on') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>
    @foreach($h['vaccinations'] as $r)
        <x-ui.tr :loop="$loop" :row="$r">
            <td>{{ $r->given_on?->format('d M Y') }}</td>
            <td>{{ $r->vaccine }}</td>
            <td class="col-num">{{ $r->dose_no ?? '—' }}</td>
            <td>@if($r->next_due_on){{ $r->next_due_on->format('d M Y') }} @if($r->isDue())<x-ui.badge tone="danger" :label="__('p9.due')" />@endif @else — @endif</td>
            <td class="ui-actions-cell">@include('academiccore::students.care.lists._actions', ['r' => $r, 'kind' => 'vaccinations'])</td>
        </x-ui.tr>
    @endforeach
</x-ui.table>

{{-- Nurse visits --}}
<x-ui.table :title="__('p9.title_visits')" :empty="__('p9.no_visits_yet')">
    <x-slot:toolbar>
        @if($access::can('create', 'visits'))
            <a href="{{ route('academic.students.care.visits.create', [$student, 'return' => $here]) }}" class="btn btn-sm"><i class="fa-solid fa-plus" aria-hidden="true"></i>{{ __('ui.add') }}</a>
        @endif
        @if($h['visitsTotal'] > 0)
            <a href="{{ route('academic.care.visits.index', ['student_id' => $student->id]) }}" class="btn btn-sm btn-ghost">{{ __('p9.view_all', ['n' => $h['visitsTotal']]) }}</a>
        @endif
    </x-slot:toolbar>
    <x-slot:head>
        <th>{{ __('ui.date') }}</th>
        <th>{{ __('p9.f_complaint') }}</th>
        <th>{{ __('p9.f_sent_home') }}</th>
        <th>{{ __('p9.f_guardian_informed') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>
    @foreach($h['visits'] as $r)
        <x-ui.tr :loop="$loop" :row="$r">
            <td>{{ $r->visited_on?->format('d M Y') }}</td>
            <td><div class="ui-cell-title">{{ $r->complaint }}</div>@if($r->action_taken)<div class="ui-cell-sub">{{ \Illuminate\Support\Str::limit($r->action_taken, 80) }}</div>@endif</td>
            <td><x-ui.badge :tone="$r->sent_home ? 'warning' : 'muted'" :label="$r->sent_home ? __('p9.yes') : __('p9.no')" /></td>
            <td><x-ui.badge :tone="$r->guardian_informed ? 'success' : ($r->sent_home ? 'danger' : 'muted')" :label="$r->guardian_informed ? __('p9.yes') : __('p9.no')" /></td>
            <td class="ui-actions-cell">@include('academiccore::students.care.lists._actions', ['r' => $r, 'kind' => 'visits'])</td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endif
