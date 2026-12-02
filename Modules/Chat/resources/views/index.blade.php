@extends('layouts.admin')
@section('title', __('ui.messages'))

@section('content')
<x-ui.page-head :title="__('ui.messages')">
    <a href="{{ route('chat.groups.index') }}" class="btn btn-ghost"><i class="fa-solid fa-user-group" aria-hidden="true"></i>{{ __('ui.groups') }}</a>
    <x-ui.btn-add :href="route('chat.contacts')" :label="__('ui.contacts')" />
</x-ui.page-head>

{{-- Conversations are the history between people, so there is nothing to edit or delete here: opening one is the action. --}}
<x-ui.table :paginator="$threads" :search="__('a9.search_conversations')" :empty="__('ui.no_messages')">
    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th>{{ __('a9.last_message') }}</th>
        <th>{{ __('ui.date') }}</th>
        <th class="col-num">{{ __('ui.unread') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($threads as $thread)
        <x-ui.tr :loop="$loop" :id="$thread['user']->id">
            <td>
                <div class="ui-cell-main">
                    <span class="ui-avatar">{{ mb_strtoupper(mb_substr((string) $thread['user']->name, 0, 1)) }}</span>
                    <div><div class="ui-cell-title">{{ $thread['user']->name }}</div></div>
                </div>
            </td>
            <td>
                <div class="ui-cell-sub">
                    @if($thread['last']->message_type === 'file')
                        <i class="fa-solid fa-paperclip" aria-hidden="true"></i> {{ $thread['last']->attachment_name }}
                    @else
                        {{ \Illuminate\Support\Str::limit((string) $thread['last']->body, 60) }}
                    @endif
                </div>
            </td>
            <td>{{ $thread['last']->created_at->diffForHumans() }}</td>
            <td class="col-num">@if($thread['unread'] > 0)<x-ui.badge tone="info" :label="$thread['unread']" />@else 0 @endif</td>
            <td class="ui-actions-cell">
                <x-ui.row-actions :view="route('chat.show', $thread['user'])" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
