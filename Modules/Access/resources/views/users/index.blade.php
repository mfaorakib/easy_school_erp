@extends('layouts.admin')
@section('title', __('ui.users'))

@section('content')
@php
    $me = auth()->user();
    $canEdit = $me->canAny(['users.edit', 'users.assign_role', 'users.reset_password']);
@endphp
<x-ui.page-head :title="__('ui.users')">
    <x-ui.btn-add :href="route('access.users.create')" can="users.create" />
</x-ui.page-head>

<x-ui.table :paginator="$users" search trash selectable
            :bulk="route('access.users.bulk')" bulk-can="users.delete">
    <x-slot:filters>
        <x-form.select name="role" :options="$roleOptions" :value="request('role')" :placeholder="__('a11.all_roles')" />
        <x-form.select name="status" :options="['active' => __('ui.active'), 'inactive' => __('ui.inactive')]" :value="request('status')" :placeholder="__('a11.all_statuses')" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th>{{ __('a11.login') }}</th>
        <th>{{ __('ui.roles') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($users as $u)
        @php $isMe = $u->is($me); @endphp
        <x-ui.tr :loop="$loop" :row="$u">
            <td>
                <div class="ui-cell-main">
                    @if($u->photoUrl())
                        <span class="ui-avatar"><img src="{{ $u->photoUrl() }}" alt=""></span>
                    @else
                        <span class="ui-avatar">{{ strtoupper(mb_substr($u->name, 0, 1)) }}</span>
                    @endif
                    <div>
                        <div class="ui-cell-title">{{ $u->name }}@if($isMe) <x-ui.badge tone="info" :label="__('a11.you')" />@endif</div>
                        <div class="ui-cell-sub">{{ $u->email ?: '—' }}</div>
                    </div>
                </div>
            </td>
            <td>
                <div>{{ $u->username ?: '—' }}</div>
                @if($u->phone)<div class="ui-cell-sub">{{ $u->phone }}</div>@endif
            </td>
            <td>
                @forelse($u->roles as $role)
                    <x-ui.badge tone="muted" :label="ucwords(str_replace('-', ' ', $role->name))" />
                @empty
                    <span class="text-muted">—</span>
                @endforelse
            </td>
            <td>
                @if($u->trashed())
                    <x-ui.badge status="trashed" :label="__('kit.trash')" />
                @else
                    <x-ui.badge :status="$u->is_active ? 'active' : 'inactive'" :label="$u->is_active ? __('ui.active') : __('ui.inactive')" />
                @endif
            </td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('access.users.show', $u)" view-can="users.view"
                    :edit="$canEdit ? route('access.users.edit', $u) : null"
                    :delete="$isMe ? null : route('access.users.destroy', $u)" delete-can="users.delete"
                    :restore="route('access.users.restore', $u->id)"
                    :force="route('access.users.force', $u->id)"
                    :trashed="$u->trashed()" :name="$u->name">
                    @if(! $u->trashed() && ! $isMe && $me->can('users.edit'))
                        <form method="POST" action="{{ route('access.users.status', $u) }}"
                              data-confirm="{{ __($u->is_active ? 'a11.confirm_deactivate' : 'a11.confirm_activate', ['name' => $u->name]) }}"
                              data-confirm-tone="neutral" data-confirm-ok="{{ __($u->is_active ? 'a11.deactivate' : 'a11.activate') }}">
                            @csrf
                            <button type="submit" class="ui-act is-extra" title="{{ __($u->is_active ? 'a11.deactivate' : 'a11.activate') }}" aria-label="{{ __($u->is_active ? 'a11.deactivate' : 'a11.activate') }}">
                                <i class="fa-solid {{ $u->is_active ? 'fa-user-slash' : 'fa-user-check' }}" aria-hidden="true"></i><span>{{ __($u->is_active ? 'a11.deactivate' : 'a11.activate') }}</span>
                            </button>
                        </form>
                    @endif
                </x-ui.row-actions>
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
