{{--
    Student profile > brothers & sisters and the family's combined fees.

        @include('academiccore::students.profile.partials.family', ['student' => $student])

    Takes $student. Optional: $family (a FamilyService::familySummary() result, if the page already has one).
    Siblings = the other students linked to the same guardian (inactive and graduated ones included, marked).
    Money columns are shown only to a viewer with fees.view; "Collect" only to one with fees.collect.
--}}
@php
    $user = auth()->user();
    $canFees = (bool) $user?->can('fees.view');
    $canCollect = (bool) $user?->can('fees.collect');
    $family = $family ?? app(\Modules\AcademicCore\Services\FamilyService::class)->familySummary($student, $canFees);
    $money = fn ($v) => $family['currency'].number_format((float) $v, 2);
    $totals = $family['totals'];
@endphp
@include('academiccore::students.profile.partials._p10-styles')

<div class="card" id="family">
    <div class="p10-tl-head">
        <h2><i class="fa-solid fa-people-roof" aria-hidden="true"></i> {{ __('p10.family_title') }}
            @if($family['has_family'])<span class="ui-count">{{ $family['siblings_count'] }}</span>@endif
        </h2>
        @if($family['has_family'] && $canFees)
            <a class="btn btn-sm btn-ghost" href="{{ route('academic.students.family', $student) }}"><i class="fa-solid fa-file-invoice-dollar" aria-hidden="true"></i>{{ __('p10.family_statement') }}</a>
        @endif
    </div>

    @if(! $family['has_family'])
        <p class="ui-cell-sub" style="margin:0">
            <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
            {{ $student->guardian_id ? __('p10.no_siblings') : __('p10.no_guardian') }}
        </p>
    @else
        @if($canFees)
            <dl class="p10-family-stats">
                <div><dt>{{ __('p10.billed') }}</dt><dd>{{ $money($totals['billed']) }}</dd></div>
                <div><dt>{{ __('p10.paid') }}</dt><dd>{{ $money($totals['paid']) }}</dd></div>
                <div class="is-due"><dt>{{ __('p10.family_due') }}</dt><dd>{{ $money($totals['due']) }}</dd></div>
                @if($totals['fines_pending'] > 0)<div><dt>{{ __('p10.fines_pending') }}</dt><dd>{{ $money($totals['fines_pending']) }}</dd></div>@endif
                @if($totals['carried'] > 0)<div><dt>{{ __('p10.carried') }}</dt><dd>{{ $money($totals['carried']) }}</dd></div>@endif
            </dl>
        @endif

        <x-ui.table :per-page="false" :empty="__('p10.no_siblings')">
            <x-slot:head>
                <th>{{ __('ui.student') }}</th>
                <th>{{ __('ui.class') }}</th>
                <th class="col-num">{{ __('ui.attendance') }}</th>
                @if($canFees)
                    <th class="col-num">{{ __('p10.billed') }}</th>
                    <th class="col-num">{{ __('p10.paid') }}</th>
                    <th class="col-num">{{ __('ui.due') }}</th>
                @endif
                <th class="col-actions">{{ __('ui.actions') }}</th>
            </x-slot:head>
            @foreach($family['members'] as $m)
                @php $s = $m['student']; @endphp
                <x-ui.tr :loop="$loop" :class="$m['is_self'] ? 'p10-self' : ''">
                    <td>
                        <div class="ui-cell-main">
                            <span class="ui-avatar">{{ \App\Support\School::initial($s->full_name) }}</span>
                            <div>
                                <div class="ui-cell-title">
                                    @if($m['is_self']){{ $s->full_name }}@else<a href="{{ route('academic.students.show', $s) }}">{{ $s->full_name }}</a>@endif
                                </div>
                                <div class="ui-cell-sub">
                                    {{ __('a1.adm_no') }} {{ $s->admission_no ?: '—' }}
                                    @if($m['is_self']) · <x-ui.badge tone="info" :label="__('p10.this_student')" />
                                    @elseif($m['status'] !== 'active') · <x-ui.badge :tone="$m['status'] === 'graduated' ? 'info' : 'muted'" :label="__('p10.status_'.$m['status'])" />
                                    @endif
                                </div>
                            </div>
                        </div>
                    </td>
                    <td>
                        {{ $m['class'] ?? '—' }}@if($m['section']) · {{ $m['section'] }}@endif
                        <div class="ui-cell-sub">{{ __('ui.roll') }} {{ $m['roll'] ?? '—' }}</div>
                    </td>
                    <td class="col-num">{{ $m['attendance'] !== null ? number_format($m['attendance'], 1).'%' : '—' }}</td>
                    @if($canFees)
                        <td class="col-num">{{ $money($m['billed']) }}</td>
                        <td class="col-num">{{ $money($m['paid']) }}</td>
                        <td class="col-num"><b @if($m['due'] > 0) style="color:var(--danger)" @endif>{{ $money($m['due']) }}</b></td>
                    @endif
                    <td class="ui-actions-cell">
                        @if(! $m['is_self'])
                            <a class="ui-act" href="{{ route('academic.students.show', $s) }}" title="{{ __('ui.view') }}" aria-label="{{ __('ui.view') }}"><i class="fa-solid fa-eye" aria-hidden="true"></i><span>{{ __('ui.view') }}</span></a>
                        @endif
                        @if($canCollect && $m['status'] === 'active')
                            <a class="ui-act is-extra" href="{{ route('fees.collect.index', ['student_id' => $s->id]) }}" title="{{ __('p10.collect_fee') }}"><i class="fa-solid fa-hand-holding-dollar" aria-hidden="true"></i><span>{{ __('p10.collect_fee') }}</span></a>
                        @endif
                    </td>
                </x-ui.tr>
            @endforeach
        </x-ui.table>
        <p class="ui-cell-sub" style="margin:.7rem 0 0">{{ __('p10.family_note') }}</p>
    @endif
</div>
