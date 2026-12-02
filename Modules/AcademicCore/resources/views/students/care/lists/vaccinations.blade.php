@extends('layouts.admin')
@section('title', __('p9.title_vaccinations'))

@section('content')
@include('academiccore::students.care.lists._head', ['exportable' => false])

<x-ui.table :paginator="$items" :search="__('p9.search_vaccinations_ph')" trash :selectable="\Modules\AcademicCore\Support\CareAccess::can('delete', 'vaccinations')"
            :bulk="route('academic.care.vaccinations.bulk')" bulk-can="studentcare.delete"
            :empty="request()->boolean('trashed') ? null : __('p9.no_vaccinations_yet')">
    <x-slot:filters>
        @if($student)<input type="hidden" name="student_id" value="{{ $student->id }}">@endif
        <x-form.select name="due" :options="['1' => __('p9.next_dose_due')]" :value="request('due')" :placeholder="__('p9.f_next_due_on')" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('p9.f_given_on') }}</th>
        <th>{{ __('ui.student') }}</th>
        <th>{{ __('p9.f_vaccine') }}</th>
        <th class="col-num">{{ __('p9.f_dose_no') }}</th>
        <th>{{ __('p9.f_next_due_on') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($items as $r)
        <x-ui.tr :loop="$loop" :row="$r">
            <td>{{ $r->given_on?->format('d M Y') }}</td>
            <td>@include('academiccore::students.care.lists._student', ['s' => $r->student])</td>
            <td>{{ $r->vaccine }}</td>
            <td class="col-num">{{ $r->dose_no ?? '—' }}</td>
            <td>
                @if($r->next_due_on)
                    {{ $r->next_due_on->format('d M Y') }}
                    @if($r->isDue())<x-ui.badge tone="danger" :label="__('p9.due')" />@endif
                @else
                    —
                @endif
            </td>
            <td class="ui-actions-cell">@include('academiccore::students.care.lists._actions', ['r' => $r, 'kind' => 'vaccinations'])</td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
