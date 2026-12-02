@extends('layouts.admin')
@section('title', __('ui.groups'))

@section('content')
<x-ui.page-head :title="__('ui.groups')" :back="route('chat.index')">
    <x-ui.btn-add :href="route('chat.groups.create')" :label="__('ui.new_group')" />
</x-ui.page-head>

<x-ui.table :paginator="$groups" :search="__('a9.search_groups')" trash selectable :bulk="route('chat.groups.bulk')">
    <x-slot:head>
        <th>{{ __('ui.group_name') }}</th>
        <th>{{ __('ui.group_type') }}</th>
        <th class="col-num">{{ __('ui.members') }}</th>
        <th>{{ __('a9.last_message') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($groups as $group)
        @php
            $row = $activity[$group->id] ?? null;
            $last = $row['last'] ?? null;
            $unread = $row['unread'] ?? 0;
            $canManage = in_array($group->id, $adminOf, true) || auth()->user()->isSuperAdmin();
        @endphp
        <x-ui.tr :loop="$loop" :row="$group">
            <td>
                <div class="ui-cell-title">{{ $group->name }}@if($unread > 0) <x-ui.badge tone="info" :label="$unread.' '.__('ui.unread')" />@endif</div>
                @if($group->description)<div class="ui-cell-sub">{{ \Illuminate\Support\Str::limit($group->description, 70) }}</div>@endif
            </td>
            <td><x-ui.badge tone="muted" :label="$group->isAdminOnly() ? __('ui.admin_only') : __('ui.open_group')" /></td>
            <td class="col-num">{{ $group->members_count }}</td>
            <td>
                @if($last)
                    <div class="ui-cell-sub">
                        @if($last->message_type === 'file')<i class="fa-solid fa-paperclip" aria-hidden="true"></i> {{ $last->attachment_name }}
                        @else{{ \Illuminate\Support\Str::limit((string) $last->body, 50) }}@endif
                    </div>
                @else
                    —
                @endif
            </td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('chat.groups.show', $group)"
                    :edit="$canManage ? route('chat.groups.edit', $group) : null"
                    :delete="$canManage ? route('chat.groups.destroy', $group) : null"
                    :restore="route('chat.groups.restore', $group->id)"
                    :force="route('chat.groups.force', $group->id)"
                    :trashed="$group->trashed()" :name="$group->name" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
