@extends('layouts.admin')
@section('title', __('ui.contacts'))

@section('content')
<x-ui.page-head :title="__('ui.contacts')" :back="route('chat.index')">
    <a href="{{ route('chat.groups.index') }}" class="btn btn-ghost"><i class="fa-solid fa-user-group" aria-hidden="true"></i>{{ __('ui.groups') }}</a>
</x-ui.page-head>

{{-- Contacts are the school's people, managed under Users - here you can only talk to them or block them. --}}
<x-ui.table :paginator="$users" :search="__('a9.search_contacts')">
    <x-slot:filters>
        <x-form.select name="role" :options="$roles" :value="request('role')" :placeholder="__('a9.all_roles')" />
        <x-form.select name="blocked" :options="['1' => __('ui.blocked')]" :value="request('blocked')" :placeholder="__('a9.everyone')" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th>{{ __('ui.email') }}</th>
        <th>{{ __('ui.role') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($users as $u)
        @php $isBlocked = in_array($u->id, $blockedIds); @endphp
        <x-ui.tr :loop="$loop" :row="$u">
            <td>
                <div class="ui-cell-main">
                    <span class="ui-avatar">{{ mb_strtoupper(mb_substr((string) $u->name, 0, 1)) }}</span>
                    <div><div class="ui-cell-title">{{ $u->name }}</div></div>
                </div>
            </td>
            <td>{{ $u->email ?: '—' }}</td>
            <td>@forelse($u->roles as $role)<x-ui.badge tone="muted" :label="ucfirst(str_replace(['-', '_'], ' ', $role->name))" /> @empty — @endforelse</td>
            <td class="ui-actions-cell">
                <x-ui.row-actions>
                    @if(! $isBlocked)
                        <a href="{{ route('chat.show', $u) }}" class="ui-act is-view" title="{{ __('ui.start_chat') }}"><i class="fa-solid fa-comment" aria-hidden="true"></i><span>{{ __('ui.start_chat') }}</span></a>
                        <form method="POST" action="{{ route('chat.block', $u) }}" data-confirm="{{ __('a9.confirm_block', ['name' => $u->name]) }}" data-confirm-ok="{{ __('ui.block') }}">
                            @csrf
                            <button type="submit" class="ui-act is-delete" title="{{ __('ui.block') }}"><i class="fa-solid fa-ban" aria-hidden="true"></i><span>{{ __('ui.block') }}</span></button>
                        </form>
                    @else
                        <x-ui.badge tone="danger" :label="__('ui.blocked')" />
                        <form method="POST" action="{{ route('chat.unblock', $u) }}">
                            @csrf @method('DELETE')
                            <button type="submit" class="ui-act is-restore" title="{{ __('ui.unblock') }}"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i><span>{{ __('ui.unblock') }}</span></button>
                        </form>
                    @endif
                </x-ui.row-actions>
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
