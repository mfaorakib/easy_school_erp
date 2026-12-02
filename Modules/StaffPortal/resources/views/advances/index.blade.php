@extends('staffportal::layouts.portal')

@section('title', __('ui.salary_advance'))

@section('content')
    <x-gp::page-header :title="__('ui.salary_advance')" :back="route('staffportal.dashboard')" :back-label="__('ui.gp_home')">
        <x-slot:actions>
            <x-gp::button :href="route('staffportal.advances.create')" icon="plus">{{ __('ui.request_advance') }}</x-gp::button>
        </x-slot:actions>
    </x-gp::page-header>

    <div class="grid-stats">
        <x-gp::stat :label="__('ui.outstanding')" :value="number_format($outstanding, 2)" icon="hand-holding-dollar" tone="warning"/>
    </div>

    @if($advances->isEmpty())
        <x-gp::card>
            <x-gp::empty-state icon="hand-holding-dollar" :text="__('ui.no_advances')"/>
        </x-gp::card>
    @else
        <x-gp::table>
            <x-slot:head>
                <th>#</th>
                <th>{{ __('ui.amount') }}</th>
                <th>{{ __('ui.recovered') }}</th>
                <th>{{ __('ui.status') }}</th>
                <th>{{ __('ui.reason') }}</th>
                <th>{{ __('a2.review_note') }}</th>
            </x-slot:head>
            @foreach($advances as $advance)
                <tr>
                    <td data-label="#" class="num">{{ $advances->firstItem() + $loop->index }}</td>
                    <td data-primary class="num">{{ number_format($advance->amount, 2) }}</td>
                    <td data-label="{{ __('ui.recovered') }}" class="num">{{ number_format($advance->recovered_amount, 2) }}</td>
                    <td data-label="{{ __('ui.status') }}">
                        <x-gp::badge :tone="match($advance->status) { 'approved' => 'success', 'rejected' => 'danger', default => 'warning' }" :dot="true">{{ __('a2.status_'.$advance->status) }}</x-gp::badge>
                    </td>
                    <td data-label="{{ __('ui.reason') }}">{{ $advance->reason ?: '—' }}</td>
                    <td data-label="{{ __('a2.review_note') }}">{{ $advance->status === 'rejected' ? ($advance->review_note ?: '—') : '—' }}</td>
                </tr>
            @endforeach
        </x-gp::table>
        <x-gp::pagination :paginator="$advances"/>
    @endif
@endsection
