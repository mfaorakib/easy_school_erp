@extends('layouts.admin')
@section('title', __('ui.roles'))

@section('content')
<x-ui.page-head :title="$role->name" :subtitle="__('ui.roles')" :back="route('access.roles.index')">
    @can('roles.edit')
        <a href="{{ route('access.roles.edit', $role) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<div class="card">
    <dl class="ui-dl">
        <div><dt>{{ __('ui.role_name') }}</dt><dd>{{ $role->name }}</dd></div>
        <div><dt>{{ __('a11.type') }}</dt><dd><x-ui.badge :tone="$isSystem ? 'info' : 'muted'" :label="$isSystem ? __('ui.system_role') : __('a11.custom_role')" /></dd></div>
        <div><dt>{{ __('ui.permissions') }}</dt><dd>{{ $role->permissions->count() }}</dd></div>
        <div><dt>{{ __('ui.assigned_users') }}</dt><dd>{{ $role->users_count }}</dd></div>
        @if($isSystem)
            <div class="is-wide"><dt>{{ __('a11.note') }}</dt><dd>{{ __('ui.system_role_note') }}</dd></div>
        @endif
    </dl>
</div>

@forelse($groups as $label => $perms)
    <div class="card">
        <h3 style="margin:0 0 .6rem;font-size:1rem">{{ $label }}</h3>
        <div>
            @foreach($perms as $key => $description)
                <x-ui.badge tone="muted" :label="$key" title="{{ $description }}" />
            @endforeach
        </div>
    </div>
@empty
    <div class="card"><x-ui.empty :text="__('a11.role_no_permissions')" /></div>
@endforelse
@endsection
