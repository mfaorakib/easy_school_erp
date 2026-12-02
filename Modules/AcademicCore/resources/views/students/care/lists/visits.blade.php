@extends('layouts.admin')
@section('title', __('p9.title_visits'))

@section('content')
@include('academiccore::students.care.lists._head', ['exportable' => true])

<x-ui.table :paginator="$items" :search="__('p9.search_visits_ph')" trash :selectable="\Modules\AcademicCore\Support\CareAccess::can('delete', 'visits')"
            :bulk="route('academic.care.visits.bulk')" bulk-can="studentcare.delete"
            :empty="request()->boolean('trashed') ? null : __('p9.no_visits_yet')">
    <x-slot:filters>
        @if($student)<input type="hidden" name="student_id" value="{{ $student->id }}">@endif
        @include('academiccore::students.care.lists._year', ['years' => $years, 'yearId' => $yearId])
        <x-form.select name="sent_home" :options="['1' => __('p9.yes'), '0' => __('p9.no')]" :value="request('sent_home')" :placeholder="__('p9.f_sent_home')" />
        <x-form.input type="date" name="from" :value="is_string(request('from')) ? request('from') : ''" aria-label="{{ __('ui.from') }}" title="{{ __('ui.from') }}" />
        <x-form.input type="date" name="to" :value="is_string(request('to')) ? request('to') : ''" aria-label="{{ __('ui.to') }}" title="{{ __('ui.to') }}" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.date') }}</th>
        <th>{{ __('ui.student') }}</th>
        <th>{{ __('p9.f_complaint') }}</th>
        <th>{{ __('p9.f_sent_home') }}</th>
        <th>{{ __('p9.f_guardian_informed') }}</th>
        <th>{{ __('p9.recorded_by') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($items as $r)
        <x-ui.tr :loop="$loop" :row="$r">
            <td>{{ $r->visited_on?->format('d M Y') }}@if($r->visit_time)<div class="ui-cell-sub">{{ substr($r->visit_time, 0, 5) }}</div>@endif</td>
            <td>@include('academiccore::students.care.lists._student', ['s' => $r->student])</td>
            <td><div class="ui-cell-title">{{ $r->complaint }}</div>@if($r->action_taken)<div class="ui-cell-sub">{{ \Illuminate\Support\Str::limit($r->action_taken, 90) }}</div>@endif</td>
            <td><x-ui.badge :tone="$r->sent_home ? 'warning' : 'muted'" :label="$r->sent_home ? __('p9.yes') : __('p9.no')" /></td>
            <td>
                <x-ui.badge :tone="$r->guardian_informed ? 'success' : ($r->sent_home ? 'danger' : 'muted')" :label="$r->guardian_informed ? __('p9.yes') : __('p9.no')" />
            </td>
            <td>{{ $r->recorder?->name ?? '—' }}</td>
            <td class="ui-actions-cell">@include('academiccore::students.care.lists._actions', ['r' => $r, 'kind' => 'visits'])</td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
