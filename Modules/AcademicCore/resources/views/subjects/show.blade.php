@extends('layouts.admin')
@section('title', __('ui.subjects'))

@section('content')
<x-ui.page-head :title="$subject->name" :subtitle="__('ui.subjects')" :back="route('academic.subjects.index')">
    @can('academic.edit')
        <a href="{{ route('academic.subjects.edit', $subject) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail>
    <div><dt>{{ __('ui.name') }}</dt><dd>{{ $subject->name }}</dd></div>
    <div><dt>{{ __('a1.code') }}</dt><dd>{{ $subject->code ?: '—' }}</dd></div>
    <div><dt>{{ __('ui.type') }}</dt><dd>{{ $subject->type === 'practical' ? __('ui.practical') : __('ui.theory') }}</dd></div>
    <div><dt>{{ __('ui.has_practical') }}</dt><dd>{{ $subject->has_practical ? __('a1.yes') : __('a1.no') }}</dd></div>
    <div><dt>{{ __('ui.pass_mark') }}</dt><dd>{{ $subject->pass_mark ?? '—' }}</dd></div>
    <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :status="$subject->is_active ? 'active' : 'inactive'" :label="$subject->is_active ? __('ui.active') : __('ui.inactive')" /></dd></div>
    <div><dt>{{ __('a1.taught_in_classes') }}</dt><dd>{{ $classes }}</dd></div>
</x-ui.detail>
@endsection
