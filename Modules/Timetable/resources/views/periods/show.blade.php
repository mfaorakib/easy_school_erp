@extends('layouts.admin')
@section('title', __('ui.periods'))

@section('content')
<x-ui.page-head :title="$period->name" :subtitle="__('ui.periods')" :back="route('timetable.periods.index')">
    @can('timetable.edit')
        <a href="{{ route('timetable.periods.edit', $period) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail>
    <div><dt>{{ __('ui.period_name') }}</dt><dd>{{ $period->name }}</dd></div>
    <div><dt>{{ __('a5.time') }}</dt><dd>{{ $period->timeLabel() }}</dd></div>
    <div><dt>{{ __('a5.position') }}</dt><dd>{{ $period->position }}</dd></div>
    <div><dt>{{ __('ui.break') }}</dt><dd><x-ui.badge :tone="$period->is_break ? 'warning' : 'muted'">{{ $period->is_break ? __('a5.yes') : __('a5.no') }}</x-ui.badge></dd></div>
    <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :status="$period->is_active ? 'active' : 'inactive'" /></dd></div>
</x-ui.detail>
@endsection
