@extends('layouts.admin')
@section('title', __('p9.title_pickups'))

@section('content')
@include('academiccore::students.care.lists._head', ['exportable' => false])

<x-ui.table :paginator="$items" :search="__('p9.search_pickups_ph')" trash :selectable="\Modules\AcademicCore\Support\CareAccess::can('delete', 'pickups')"
            :bulk="route('academic.care.pickups.bulk')" bulk-can="studentcare.delete"
            :empty="request()->boolean('trashed') ? null : __('p9.no_pickups_yet')">
    <x-slot:filters>
        @if($student)<input type="hidden" name="student_id" value="{{ $student->id }}">@endif
        <x-form.select name="unlisted" :options="['1' => __('p9.yes')]" :value="request('unlisted')" :placeholder="__('p9.unlisted_only')" />
        <x-form.input type="date" name="from" :value="is_string(request('from')) ? request('from') : ''" aria-label="{{ __('ui.from') }}" title="{{ __('ui.from') }}" />
        <x-form.input type="date" name="to" :value="is_string(request('to')) ? request('to') : ''" aria-label="{{ __('ui.to') }}" title="{{ __('ui.to') }}" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('p9.f_picked_up_at') }}</th>
        <th>{{ __('ui.student') }}</th>
        <th>{{ __('p9.f_picked_up_by') }}</th>
        <th>{{ __('p9.f_reason') }}</th>
        <th>{{ __('p9.recorded_by') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($items as $r)
        <x-ui.tr :loop="$loop" :row="$r">
            <td>{{ $r->picked_up_at?->format('d M Y H:i') }}</td>
            <td>@include('academiccore::students.care.lists._student', ['s' => $r->student])</td>
            <td>
                {{ $r->picked_up_by }}
                <div><x-ui.badge :tone="$r->was_authorised ? 'success' : 'danger'" :label="$r->was_authorised ? __('p9.authorised') : __('p9.no_unlisted')" /></div>
            </td>
            <td>{{ $r->reason ?: '—' }}</td>
            <td>{{ $r->recorder?->name ?? '—' }}</td>
            <td class="ui-actions-cell">@include('academiccore::students.care.lists._actions', ['r' => $r, 'kind' => 'pickups'])</td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
