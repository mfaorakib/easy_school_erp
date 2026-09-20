@extends('layouts.admin')
@section('title', $alumnus->name)

@section('content')
<div class="page-head"><h1>{{ $alumnus->name }} <small style="opacity:.6">{{ $alumnus->passing_year }}</small></h1>
    <div class="actions">
        <a href="{{ route('alumni.edit', $alumnus) }}" class="btn btn-sm btn-ghost">{{ __('ui.edit') }}</a>
        <a href="{{ route('alumni.index') }}" class="btn btn-sm btn-ghost">{{ __('ui.back') }}</a>
    </div>
</div>

<div class="card">
    <div class="grid">
        <div><label>{{ __('ui.student') }}</label><div>{{ $alumnus->student->full_name ?? '—' }}</div></div>
        <div><label>{{ __('ui.email') }}</label><div>{{ $alumnus->email ?? '—' }}</div></div>
        <div><label>{{ __('ui.phone') }}</label><div>{{ $alumnus->phone ?? '—' }}</div></div>
        <div><label>{{ __('ui.passing_year') }}</label><div>{{ $alumnus->passing_year }}</div></div>
        <div><label>{{ __('ui.last_class') }}</label><div>{{ $alumnus->last_class ?? '—' }}</div></div>
        <div><label>{{ __('ui.current_occupation') }}</label><div>{{ $alumnus->current_occupation ?? '—' }}</div></div>
        <div><label>{{ __('ui.current_organization') }}</label><div>{{ $alumnus->current_organization ?? '—' }}</div></div>
        <div><label>{{ __('ui.status') }}</label><div><span class="badge">{{ $alumnus->is_active ? __('ui.active') : __('ui.inactive') }}</span></div></div>
        @if($alumnus->facebook_url)
        <div><label>Facebook</label><div><a href="{{ $alumnus->facebook_url }}" target="_blank" rel="noopener">{{ $alumnus->facebook_url }}</a></div></div>
        @endif
        @if($alumnus->linkedin_url)
        <div><label>LinkedIn</label><div><a href="{{ $alumnus->linkedin_url }}" target="_blank" rel="noopener">{{ $alumnus->linkedin_url }}</a></div></div>
        @endif
    </div>
    @if($alumnus->address)
        <div style="margin-top:1rem"><label>{{ __('ui.address') }}</label><div>{{ $alumnus->address }}</div></div>
    @endif
    @if($alumnus->bio)
        <div style="margin-top:1rem"><label>{{ __('ui.bio') }}</label><div>{{ $alumnus->bio }}</div></div>
    @endif
</div>
@endsection
