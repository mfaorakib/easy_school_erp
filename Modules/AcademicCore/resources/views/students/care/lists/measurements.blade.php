@extends('layouts.admin')
@section('title', __('p9.title_measurements'))

@section('content')
@include('academiccore::students.care.lists._head', ['exportable' => false])

<x-ui.table :paginator="$items" :search="__('p9.search_measurements_ph')" trash :selectable="\Modules\AcademicCore\Support\CareAccess::can('delete', 'measurements')"
            :bulk="route('academic.care.measurements.bulk')" bulk-can="studentcare.delete"
            :empty="request()->boolean('trashed') ? null : __('p9.no_measurements_yet')">
    <x-slot:filters>
        @if($student)<input type="hidden" name="student_id" value="{{ $student->id }}">@endif
        <x-form.input type="date" name="from" :value="is_string(request('from')) ? request('from') : ''" aria-label="{{ __('ui.from') }}" title="{{ __('ui.from') }}" />
        <x-form.input type="date" name="to" :value="is_string(request('to')) ? request('to') : ''" aria-label="{{ __('ui.to') }}" title="{{ __('ui.to') }}" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('p9.f_measured_on') }}</th>
        <th>{{ __('ui.student') }}</th>
        <th class="col-num">{{ __('p9.f_height_cm') }}</th>
        <th class="col-num">{{ __('p9.f_weight_kg') }}</th>
        <th class="col-num">{{ __('p9.bmi') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($items as $r)
        <x-ui.tr :loop="$loop" :row="$r">
            <td>{{ $r->measured_on?->format('d M Y') }}</td>
            <td>@include('academiccore::students.care.lists._student', ['s' => $r->student])</td>
            <td class="col-num">{{ $r->height_cm !== null ? rtrim(rtrim(number_format($r->height_cm, 1), '0'), '.') : '—' }}</td>
            <td class="col-num">{{ $r->weight_kg !== null ? rtrim(rtrim(number_format($r->weight_kg, 1), '0'), '.') : '—' }}</td>
            <td class="col-num">{{ $r->bmi ?? '—' }}</td>
            <td class="ui-actions-cell">@include('academiccore::students.care.lists._actions', ['r' => $r, 'kind' => 'measurements'])</td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
