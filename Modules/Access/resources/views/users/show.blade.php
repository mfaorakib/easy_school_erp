@extends('layouts.admin')
@section('title', __('ui.users'))

@section('content')
<x-ui.page-head :title="$user->name" :subtitle="__('ui.users')" :back="route('access.users.index')">
    @if(auth()->user()->canAny(['users.edit', 'users.assign_role', 'users.reset_password']))
        <a href="{{ route('access.users.edit', $user) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endif
</x-ui.page-head>

<div class="card">
    <dl class="ui-dl">
        <div><dt>{{ __('ui.name') }}</dt><dd>{{ $user->name }}</dd></div>
        <div><dt>{{ __('ui.username') }}</dt><dd>{{ $user->username ?: '—' }}</dd></div>
        <div><dt>{{ __('ui.email') }}</dt><dd>{{ $user->email ?: '—' }}</dd></div>
        <div><dt>{{ __('ui.phone') }}</dt><dd>{{ $user->phone ?: '—' }}</dd></div>
        <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :status="$user->is_active ? 'active' : 'inactive'" :label="$user->is_active ? __('ui.active') : __('ui.inactive')" /></dd></div>
        <div><dt>{{ __('a11.created') }}</dt><dd>{{ optional($user->created_at)->format('d M Y, H:i') }}</dd></div>
        <div class="is-wide"><dt>{{ __('ui.roles') }}</dt><dd>
            @forelse($user->roles as $role)
                <x-ui.badge tone="muted" :label="ucwords(str_replace('-', ' ', $role->name))" />
            @empty
                —
            @endforelse
        </dd></div>
    </dl>
</div>
@endsection
