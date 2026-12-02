@extends('layouts.admin')
@section('title', __('ui.members'))

@section('content')
<x-ui.page-head :title="$group->name.' — '.__('ui.members')" :back="route('chat.groups.show', $group)" />

@if($isAdmin && $candidates->isNotEmpty())
    <x-form :action="route('chat.groups.members.add', $group)" :submit="__('ui.add_member')">
        <x-form.select name="user_id" :label="__('ui.add_member')" :options="$candidates" required :placeholder="__('a9.pick_person')" />
    </x-form>
@elseif($isAdmin)
    <div class="card"><x-ui.empty :text="__('a9.everyone_is_member')" icon="fa-user-group" /></div>
@endif

{{-- Members are rows of the group, not records of their own: removing one is immediate (no trash). --}}
<x-ui.table :paginator="$members" :search="__('a9.search_members')">
    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th>{{ __('ui.email') }}</th>
        <th>{{ __('ui.role') }}</th>
        @if($isAdmin)<th class="col-actions">{{ __('ui.actions') }}</th>@endif
    </x-slot:head>

    @foreach($members as $m)
        <x-ui.tr :loop="$loop" :row="$m">
            <td>
                <div class="ui-cell-main">
                    <span class="ui-avatar">{{ mb_strtoupper(mb_substr((string) $m->user?->name, 0, 1)) }}</span>
                    <div><div class="ui-cell-title">{{ $m->user?->name }}</div></div>
                </div>
            </td>
            <td>{{ $m->user?->email ?: '—' }}</td>
            <td><x-ui.badge :tone="$m->isAdmin() ? 'success' : 'muted'" :label="$m->isAdmin() ? __('ui.admin') : __('ui.member')" /></td>
            @if($isAdmin)
                <td class="ui-actions-cell">
                    <x-ui.row-actions>
                        <form method="POST" action="{{ route('chat.groups.members.role', [$group, $m->user_id]) }}">
                            @csrf @method('PUT')
                            <input type="hidden" name="role" value="{{ $m->isAdmin() ? 'member' : 'admin' }}">
                            <button type="submit" class="ui-act is-edit" title="{{ $m->isAdmin() ? __('ui.make_member') : __('ui.make_admin') }}"><i class="fa-solid fa-user-shield" aria-hidden="true"></i><span>{{ $m->isAdmin() ? __('ui.make_member') : __('ui.make_admin') }}</span></button>
                        </form>
                        <form method="POST" action="{{ route('chat.groups.members.remove', [$group, $m->user_id]) }}"
                              data-confirm="{{ __('a9.confirm_remove_member', ['name' => $m->user?->name]) }}" data-confirm-ok="{{ __('a9.remove') }}">
                            @csrf @method('DELETE')
                            <button type="submit" class="ui-act is-delete" title="{{ __('a9.remove') }}"><i class="fa-solid fa-user-minus" aria-hidden="true"></i><span>{{ __('a9.remove') }}</span></button>
                        </form>
                    </x-ui.row-actions>
                </td>
            @endif
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
