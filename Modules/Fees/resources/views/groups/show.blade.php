@extends('layouts.admin')
@section('title', __('ui.fee_groups'))

@section('content')
<x-ui.page-head :title="$group->name" :subtitle="__('ui.fee_groups')" :back="route('fees.groups.index')">
    @can('fees.masters.edit')
        <a href="{{ route('fees.groups.edit', $group) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<div class="card">
    <dl class="ui-dl">
        <div><dt>{{ __('ui.name') }}</dt><dd>{{ $group->name }}</dd></div>
        <div><dt>{{ __('ui.description') }}</dt><dd>{{ $group->description ?: '—' }}</dd></div>
        <div><dt>{{ __('ui.fee_masters') }}</dt><dd>{{ $group->masters_count }}</dd></div>
        <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :status="$group->is_active ? 'active' : 'inactive'" /></dd></div>
    </dl>
</div>
@endsection
