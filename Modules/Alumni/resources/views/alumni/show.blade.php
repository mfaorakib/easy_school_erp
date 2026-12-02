@extends('layouts.admin')
@section('title', $alumnus->name)

@section('content')
<x-ui.page-head :title="$alumnus->name" :subtitle="__('ui.passing_year').': '.$alumnus->passing_year" :back="route('alumni.index')">
    @can('alumni.edit')
        <a href="{{ route('alumni.edit', $alumnus) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail>
    <div><dt>{{ __('ui.student') }}</dt><dd>{{ $alumnus->student->full_name ?? '—' }}</dd></div>
    <div><dt>{{ __('ui.email') }}</dt><dd>{{ $alumnus->email ?: '—' }}</dd></div>
    <div><dt>{{ __('ui.phone') }}</dt><dd>{{ $alumnus->phone ?: '—' }}</dd></div>
    <div><dt>{{ __('ui.passing_year') }}</dt><dd>{{ $alumnus->passing_year }}</dd></div>
    <div><dt>{{ __('ui.last_class') }}</dt><dd>{{ $alumnus->last_class ?: '—' }}</dd></div>
    <div><dt>{{ __('ui.current_occupation') }}</dt><dd>{{ $alumnus->current_occupation ?: '—' }}</dd></div>
    <div><dt>{{ __('ui.current_organization') }}</dt><dd>{{ $alumnus->current_organization ?: '—' }}</dd></div>
    <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :status="$alumnus->is_active ? 'active' : 'inactive'" :label="$alumnus->is_active ? __('ui.active') : __('ui.inactive')" /></dd></div>
    @if($alumnus->facebook_url)
        <div><dt>Facebook</dt><dd><a href="{{ $alumnus->facebook_url }}" target="_blank" rel="noopener">{{ $alumnus->facebook_url }}</a></dd></div>
    @endif
    @if($alumnus->linkedin_url)
        <div><dt>LinkedIn</dt><dd><a href="{{ $alumnus->linkedin_url }}" target="_blank" rel="noopener">{{ $alumnus->linkedin_url }}</a></dd></div>
    @endif
    @if($alumnus->address)
        <div class="is-wide"><dt>{{ __('ui.address') }}</dt><dd>{{ $alumnus->address }}</dd></div>
    @endif
    @if($alumnus->bio)
        <div class="is-wide"><dt>{{ __('ui.bio') }}</dt><dd>{{ $alumnus->bio }}</dd></div>
    @endif
</x-ui.detail>
@endsection
