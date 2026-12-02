{{--
    Student profile > Clubs, sports & awards. Takes $student. Clubs quick list, awards highlight, recent activities.
    Renders nothing without studentcare.view.
--}}
@php $access = \Modules\AcademicCore\Support\CareAccess::class; @endphp
@if($access::view())
@php
    $a = app(\Modules\AcademicCore\Services\StudentCareService::class)->activitiesPanel($student);
    $here = request()->getRequestUri();
    $seeCertificate = auth()->user()?->can('documents.generate');
@endphp

@if($a['awards']->isNotEmpty() || $a['clubs']->isNotEmpty())
<div class="card" id="care-activities">
    @if($a['awards']->isNotEmpty())
        <div class="ui-table-title"><h2><i class="fa-solid fa-trophy" aria-hidden="true"></i> {{ __('p9.awards') }}</h2><span class="ui-count">{{ $a['awards']->count() }}</span></div>
        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:.8rem;margin-bottom:1rem">
            @foreach($a['awards'] as $award)
                <div style="padding:.7rem .9rem;background:var(--surface-2);border:1px solid var(--border);border-radius:11px">
                    <div class="ui-cell-title"><i class="fa-solid fa-medal" aria-hidden="true"></i> {{ $award->title }}</div>
                    <div class="ui-cell-sub">
                        {{ $award->position ?: '' }}@if($award->position && $award->level) · @endif{{ $award->level ? __('p9.level_'.$award->level) : '' }}
                    </div>
                    <div class="ui-cell-sub">{{ $award->activity_date?->format('d M Y') }}@if($award->organiser) · {{ $award->organiser }}@endif</div>
                    @if($award->certificate_log_id && $seeCertificate)
                        <a href="{{ route('documents.certificates.replay', $award->certificate_log_id) }}" target="_blank" rel="noopener" class="ui-cell-sub"><i class="fa-solid fa-certificate" aria-hidden="true"></i> {{ __('p9.view_certificate') }}</a>
                    @endif
                </div>
            @endforeach
        </div>
    @endif
    @if($a['clubs']->isNotEmpty())
        <div class="ui-table-title"><h2><i class="fa-solid fa-people-group" aria-hidden="true"></i> {{ __('p9.clubs') }}</h2><span class="ui-count">{{ $a['clubs']->count() }}</span></div>
        <div style="display:flex;gap:.4rem;flex-wrap:wrap">
            @foreach($a['clubs'] as $club)<x-ui.badge tone="info" :label="$club->title.($club->position ? ' · '.$club->position : '')" />@endforeach
        </div>
    @endif
</div>
@endif

<x-ui.table :title="__('p9.title_activities')" :empty="__('p9.no_activities_yet')">
    <x-slot:toolbar>
        @if($access::can('create', 'activities'))
            <a href="{{ route('academic.students.care.activities.create', [$student, 'return' => $here]) }}" class="btn btn-sm"><i class="fa-solid fa-plus" aria-hidden="true"></i>{{ __('ui.add') }}</a>
        @endif
        @if($a['activitiesTotal'] > 0)
            <a href="{{ route('academic.care.activities.index', ['student_id' => $student->id]) }}" class="btn btn-sm btn-ghost">{{ __('p9.view_all', ['n' => $a['activitiesTotal']]) }}</a>
        @endif
    </x-slot:toolbar>
    <x-slot:head>
        <th>{{ __('ui.date') }}</th>
        <th>{{ __('p9.f_kind') }}</th>
        <th>{{ __('p9.f_title') }}</th>
        <th>{{ __('p9.f_level') }}</th>
        <th>{{ __('p9.f_position') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>
    @foreach($a['activities'] as $r)
        <x-ui.tr :loop="$loop" :row="$r">
            <td>{{ $r->activity_date?->format('d M Y') }}</td>
            <td><x-ui.badge :tone="$r->isAward() ? 'warning' : 'info'" :label="__('p9.akind_'.$r->kind)" /></td>
            <td><div class="ui-cell-title">@if($r->isAward())<i class="fa-solid fa-trophy" aria-hidden="true"></i> @endif{{ $r->title }}</div>@if($r->organiser)<div class="ui-cell-sub">{{ $r->organiser }}</div>@endif</td>
            <td>{{ $r->level ? __('p9.level_'.$r->level) : '—' }}</td>
            <td>{{ $r->position ?: '—' }}</td>
            <td class="ui-actions-cell">@include('academiccore::students.care.lists._actions', ['r' => $r, 'kind' => 'activities'])</td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endif
