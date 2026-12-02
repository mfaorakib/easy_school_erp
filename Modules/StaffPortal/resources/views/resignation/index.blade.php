@extends('staffportal::layouts.portal')

@section('title', __('ui.resignation'))

@section('content')
    <x-gp::page-header :title="__('ui.resignation')" :back="route('staffportal.dashboard')" :back-label="__('ui.gp_home')">
        @if($canApply)
            <x-slot:actions>
                <x-gp::button :href="route('staffportal.resignation.create')" icon="plus">{{ __('ui.submit_resignation') }}</x-gp::button>
            </x-slot:actions>
        @endif
    </x-gp::page-header>

    @if($applications->isEmpty())
        <x-gp::card>
            <x-gp::empty-state icon="person-walking-arrow-right" :text="__('ui.no_resignations')"/>
        </x-gp::card>
    @else
        <x-gp::table>
            <x-slot:head>
                <th>#</th>
                <th>{{ __('ui.intended_last_day') }}</th>
                <th>{{ __('ui.status') }}</th>
                <th>{{ __('ui.reason') }}</th>
                <th>{{ __('a2.review_note') }}</th>
            </x-slot:head>
            @foreach($applications as $application)
                <tr>
                    <td data-label="#" class="num">{{ $applications->firstItem() + $loop->index }}</td>
                    <td data-primary>{{ $application->intended_last_day?->format('d M Y') }}</td>
                    <td data-label="{{ __('ui.status') }}">
                        <x-gp::badge :tone="match($application->status) { 'approved' => 'success', 'rejected' => 'danger', default => 'warning' }" :dot="true">{{ __('a2.status_'.$application->status) }}</x-gp::badge>
                    </td>
                    <td data-label="{{ __('ui.reason') }}">{{ $application->reason ?: '—' }}</td>
                    <td data-label="{{ __('a2.review_note') }}">{{ $application->status === 'rejected' ? ($application->review_note ?: '—') : '—' }}</td>
                </tr>
            @endforeach
        </x-gp::table>
        <x-gp::pagination :paginator="$applications"/>
    @endif
@endsection
