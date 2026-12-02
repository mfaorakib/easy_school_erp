@extends('layouts.admin')
@section('title', __('p9.title_contacts'))

@section('content')
@include('academiccore::students.care.lists._head', ['exportable' => true])

<x-ui.table :paginator="$items" :search="__('p9.search_contacts_ph')" trash :selectable="\Modules\AcademicCore\Support\CareAccess::can('delete', 'contacts')"
            :bulk="route('academic.care.contacts.bulk')" bulk-can="studentcare.delete"
            :empty="request()->boolean('trashed') ? null : __('p9.no_contacts_yet')">
    <x-slot:filters>
        @if($student)<input type="hidden" name="student_id" value="{{ $student->id }}">@endif
        <x-form.select name="pickup" :options="['1' => __('p9.yes')]" :value="request('pickup')" :placeholder="__('p9.f_can_pickup')" />
        <x-form.select name="emergency" :options="['1' => __('p9.yes')]" :value="request('emergency')" :placeholder="__('p9.f_is_emergency')" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.student') }}</th>
        <th>{{ __('ui.name') }}</th>
        <th>{{ __('p9.f_relation') }}</th>
        <th>{{ __('ui.mobile') }}</th>
        <th>{{ __('p9.f_priority') }}</th>
        <th>{{ __('p9.f_role') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($items as $r)
        <x-ui.tr :loop="$loop" :row="$r">
            <td>@include('academiccore::students.care.lists._student', ['s' => $r->student])</td>
            <td>
                <div class="ui-cell-main">
                    @if($r->photoUrl())<img src="{{ $r->photoUrl() }}" alt="" style="width:36px;height:36px;border-radius:50%;object-fit:cover">@else<span class="ui-avatar">{{ mb_strtoupper(mb_substr($r->name, 0, 1)) }}</span>@endif
                    <div><div class="ui-cell-title">{{ $r->name }}</div>@if($r->id_no)<div class="ui-cell-sub">{{ $r->id_no }}</div>@endif</div>
                </div>
            </td>
            <td>{{ $r->relation }}</td>
            <td>{{ $r->phones() }}</td>
            <td class="col-num">{{ $r->priority }}</td>
            <td>
                @if($r->is_emergency)<x-ui.badge tone="danger" :label="__('p9.role_emergency')" />@endif
                @if($r->can_pickup)<x-ui.badge tone="success" :label="__('p9.role_pickup')" />@endif
            </td>
            <td class="ui-actions-cell">@include('academiccore::students.care.lists._actions', ['r' => $r, 'kind' => 'contacts'])</td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
