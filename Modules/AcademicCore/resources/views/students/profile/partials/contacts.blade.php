{{--
    Student profile > Emergency contacts & pickup. Takes $student. Who may collect the student, every contact,
    "add from guardian", and the pickup register. Renders nothing without studentcare.view.
--}}
@php $access = \Modules\AcademicCore\Support\CareAccess::class; @endphp
@if($access::view())
@php
    $c = app(\Modules\AcademicCore\Services\StudentCareService::class)->contactsPanel($student);
    $here = request()->getRequestUri();
@endphp

{{-- Who may collect the student --}}
<div class="card" id="care-contacts">
    <div class="ui-table-title">
        <h2><i class="fa-solid fa-person-walking-luggage" aria-hidden="true"></i> {{ __('p9.authorised_pickup') }}</h2>
        @if($access::can('create', 'pickups'))
            <a href="{{ route('academic.students.care.pickups.create', [$student, 'return' => $here]) }}" class="btn btn-sm"><i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i>{{ __('p9.record_pickup') }}</a>
        @endif
    </div>
    @if($c['pickupPersons']->isEmpty())
        <x-ui.empty :text="__('p9.no_authorised_persons')" />
    @else
        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:.8rem">
            @foreach($c['pickupPersons'] as $p)
                <div class="ui-cell-main" style="padding:.7rem .9rem;background:var(--surface-2);border:1px solid var(--border);border-radius:11px">
                    @if($p->photoUrl())<img src="{{ $p->photoUrl() }}" alt="{{ $p->name }}" style="width:48px;height:48px;border-radius:50%;object-fit:cover">@else<span class="ui-avatar">{{ mb_strtoupper(mb_substr($p->name, 0, 1)) }}</span>@endif
                    <div>
                        <div class="ui-cell-title">{{ $p->name }}</div>
                        <div class="ui-cell-sub">{{ $p->relation }} · {{ $p->phone }}</div>
                        @if($p->id_no)<div class="ui-cell-sub">{{ __('p9.f_id_no') }}: {{ $p->id_no }}</div>@endif
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>

{{-- All contacts --}}
<x-ui.table :title="__('p9.title_contacts')" :empty="__('p9.no_contacts_yet')">
    <x-slot:toolbar>
        @if($access::can('create', 'contacts'))
            <a href="{{ route('academic.students.care.contacts.create', [$student, 'return' => $here]) }}" class="btn btn-sm"><i class="fa-solid fa-plus" aria-hidden="true"></i>{{ __('ui.add') }}</a>
            @if($c['guardianOptions'])
                <x-form :action="route('academic.students.care.contacts.from-guardian', $student)" :card="false" :grid="false" :submit="__('p9.add_from_guardian')" class="ui-filter">
                    <input type="hidden" name="return" value="{{ $here }}">
                    <x-form.select name="who" :options="$c['guardianOptions']" :blank="false" required aria-label="{{ __('p9.add_from_guardian') }}" />
                </x-form>
            @endif
        @endif
    </x-slot:toolbar>
    <x-slot:head>
        <th class="col-num">{{ __('p9.f_priority') }}</th>
        <th>{{ __('ui.name') }}</th>
        <th>{{ __('p9.f_relation') }}</th>
        <th>{{ __('ui.mobile') }}</th>
        <th>{{ __('p9.f_role') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>
    @foreach($c['contacts'] as $r)
        <x-ui.tr :loop="$loop" :row="$r">
            <td class="col-num">{{ $r->priority }}</td>
            <td><div class="ui-cell-title">{{ $r->name }}</div>@if($r->address)<div class="ui-cell-sub">{{ \Illuminate\Support\Str::limit($r->address, 60) }}</div>@endif</td>
            <td>{{ $r->relation }}</td>
            <td>{{ $r->phones() }}</td>
            <td>
                @if($r->is_emergency)<x-ui.badge tone="danger" :label="__('p9.role_emergency')" />@endif
                @if($r->can_pickup)<x-ui.badge tone="success" :label="__('p9.role_pickup')" />@endif
            </td>
            <td class="ui-actions-cell">@include('academiccore::students.care.lists._actions', ['r' => $r, 'kind' => 'contacts'])</td>
        </x-ui.tr>
    @endforeach
</x-ui.table>

{{-- Pickup register --}}
<x-ui.table :title="__('p9.title_pickups')" :empty="__('p9.no_pickups_yet')">
    <x-slot:toolbar>
        @if($c['pickupsTotal'] > 0)
            <a href="{{ route('academic.care.pickups.index', ['student_id' => $student->id]) }}" class="btn btn-sm btn-ghost">{{ __('p9.view_all', ['n' => $c['pickupsTotal']]) }}</a>
        @endif
    </x-slot:toolbar>
    <x-slot:head>
        <th>{{ __('p9.f_picked_up_at') }}</th>
        <th>{{ __('p9.f_picked_up_by') }}</th>
        <th>{{ __('p9.f_reason') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>
    @foreach($c['pickups'] as $r)
        <x-ui.tr :loop="$loop" :row="$r">
            <td>{{ $r->picked_up_at?->format('d M Y H:i') }}</td>
            <td>{{ $r->picked_up_by }}<div><x-ui.badge :tone="$r->was_authorised ? 'success' : 'danger'" :label="$r->was_authorised ? __('p9.authorised') : __('p9.no_unlisted')" /></div></td>
            <td>{{ $r->reason ?: '—' }}</td>
            <td class="ui-actions-cell">@include('academiccore::students.care.lists._actions', ['r' => $r, 'kind' => 'pickups'])</td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endif
