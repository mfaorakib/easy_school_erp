@extends('guardianportal::layouts.portal')

@section('title', __('ui.my_leave_requests'))

@section('content')
    @use('Modules\GuardianPortal\Support\PortalFormat', 'F')

    <x-gp::page-header :title="__('ui.my_leave_requests')" :subtitle="$student->full_name"
                       :back="route('portal.children.show', $student->id)" :back-label="$student->full_name"/>

    <div class="split">
        <x-gp::card :title="__('ui.request_leave')">
            <form method="POST" action="{{ route('portal.children.leave.store', $student->id) }}">
                @csrf

                <x-gp::field name="leave_type_id" type="select" :label="__('ui.leave_types')" required>
                    @foreach($types as $type)
                        <option value="{{ $type->id }}" @selected(old('leave_type_id') == $type->id)>
                            {{ $type->name }} ({{ $type->days_allowed }} {{ __('ui.days_allowed') }})
                        </option>
                    @endforeach
                </x-gp::field>

                <div class="form-grid">
                    <x-gp::field name="from_date" type="date" :label="__('ui.from_date')" required/>
                    <x-gp::field name="to_date" type="date" :label="__('ui.to_date')" required/>
                </div>

                <x-gp::field name="reason" type="textarea" :label="__('ui.reason')" maxlength="1000" rows="3"/>

                <div class="form-actions">
                    <x-gp::button type="submit" icon="paper-plane">{{ __('ui.request_leave') }}</x-gp::button>
                </div>
            </form>
        </x-gp::card>

        <div>
            @if($requests->isEmpty())
                <x-gp::card :title="__('ui.my_leave_requests')">
                    <x-gp::empty-state icon="envelope-open-text" :text="__('ui.no_leave_requests')"/>
                </x-gp::card>
            @else
                <x-gp::table :title="__('ui.my_leave_requests')">
                    <x-slot:head>
                        <th>{{ __('ui.leave_types') }}</th>
                        <th>{{ __('ui.from_date') }}</th>
                        <th>{{ __('ui.to_date') }}</th>
                        <th>{{ __('ui.days') }}</th>
                        <th>{{ __('ui.status') }}</th>
                        <th>{{ __('ui.gp_review_note') }}</th>
                    </x-slot:head>
                    @foreach($requests as $req)
                        <tr>
                            <td data-primary>{{ optional($req->type)->name }}</td>
                            <td data-label="{{ __('ui.from_date') }}">{{ F::date($req->from_date) }}</td>
                            <td data-label="{{ __('ui.to_date') }}">{{ F::date($req->to_date) }}</td>
                            <td data-label="{{ __('ui.days') }}" class="num">{{ $req->days }}</td>
                            <td data-label="{{ __('ui.status') }}"><x-gp::badge :tone="F::leaveTone($req->status)" :dot="true">{{ F::leaveLabel($req->status) }}</x-gp::badge></td>
                            <td data-label="{{ __('ui.gp_review_note') }}">{{ $req->review_note ?: '—' }}</td>
                        </tr>
                    @endforeach
                </x-gp::table>
                <x-gp::pagination :paginator="$requests"/>
            @endif
        </div>
    </div>
@endsection
