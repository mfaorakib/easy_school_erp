@php
    $rows = $d['rows'];
    $n = $d['counts'];
    $year = $d['year'];
@endphp

<div class="tp-split">
    <div class="card">
        <h3 class="tp-sec-title"><i class="fa-solid fa-circle-info" aria-hidden="true"></i> {{ __('p11.teaching_load') }}@if($year) <span class="ui-cell-sub">· {{ $year->title }}</span>@endif</h3>
        <ul class="tp-list">
            <li><span>{{ __('p11.classes_taught') }}</span><b>{{ $n['classes'] }}</b></li>
            <li><span>{{ __('p11.subjects_taught') }}</span><b>{{ $n['subjects'] }}</b></li>
            <li><span>{{ __('p11.periods_per_week') }}</span><b>{{ $n['periods'] }}</b></li>
        </ul>
    </div>
    <div class="card">
        <h3 class="tp-sec-title"><i class="fa-solid fa-user-tie" aria-hidden="true"></i> {{ __('p11.class_teacher_of') }}</h3>
        @if($d['classTeacher']->isNotEmpty())
            <div class="tp-chips">
                @foreach($d['classTeacher'] as $r)
                    <span class="tp-chip"><b>{{ $r['class'] }}</b> · {{ $r['section'] }} · {{ __('p11.n_students', ['n' => $r['students']]) }}</span>
                @endforeach
            </div>
        @else
            <x-ui.empty :text="__('p11.not_class_teacher')" icon="fa-user-tie" />
        @endif
    </div>
</div>

<x-ui.table :title="__('p11.classes_they_teach')" :empty="__('p11.no_assignments')">
    <x-slot:head>
        <th>{{ __('p11.class') }}</th><th>{{ __('p11.section') }}</th><th>{{ __('p11.subjects') }}</th>
        <th class="col-num">{{ __('p11.students') }}</th><th>{{ __('p11.role') }}</th>
    </x-slot:head>
    @foreach($rows as $r)
        <x-ui.tr :loop="$loop">
            <td><div class="ui-cell-title">{{ $r['class'] }}</div></td>
            <td>{{ $r['section'] }}</td>
            <td>
                @if($r['subjects'])
                    <div class="tp-chips">@foreach($r['subjects'] as $s)<span class="tp-chip">{{ $s }}</span>@endforeach</div>
                @else — @endif
            </td>
            <td class="col-num">{{ $r['students'] }}</td>
            <td>
                @if($r['class_teacher'])<x-ui.badge tone="info" :label="__('p11.class_teacher')" />@endif
                @if($r['subjects'])<x-ui.badge tone="muted" :label="__('p11.subject_teacher')" />@endif
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>

@if($d['routine'] !== null)
    @include('humanresource::staff.profile.partials.routine-grid', ['routine' => $d['routine'], 'year' => $year])
@endif
