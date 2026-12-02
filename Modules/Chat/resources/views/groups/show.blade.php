@extends('layouts.admin')
@section('title', $group->name)

@section('content')
<style>
    /* Group list beside the thread on a wide screen; stacked (thread first) on a phone. */
    .chat-split{display:grid;grid-template-columns:minmax(0,18rem) minmax(0,1fr);gap:1rem;align-items:start}
    .chat-split .chat-pane-list{display:flex;flex-direction:column;gap:.25rem}
    .chat-split .chat-pane-list a{display:flex;justify-content:space-between;align-items:center;gap:.5rem;padding:.55rem .7rem;border-radius:10px;text-decoration:none;min-height:44px}
    .chat-split .chat-pane-list a.is-on{font-weight:700;background:var(--surface-2)}
    @media (max-width:820px){ .chat-split{grid-template-columns:minmax(0,1fr)} .chat-split .chat-pane-thread{order:-1} }
</style>

<x-ui.page-head :title="$group->name" :subtitle="$group->isAdminOnly() ? __('ui.admin_only') : __('ui.open_group')" :back="route('chat.groups.index')">
    <a href="{{ route('chat.groups.members', $group) }}" class="btn btn-ghost"><i class="fa-solid fa-users" aria-hidden="true"></i>{{ __('ui.members') }}</a>
</x-ui.page-head>

<div class="chat-split">
    {{-- Left pane: my groups --}}
    <div class="card chat-pane-list">
        @forelse($groups as $row)
            <a href="{{ route('chat.groups.show', $row['group']) }}" class="{{ $row['group']->id === $group->id ? 'is-on' : '' }}">
                <span>{{ $row['group']->name }}</span>
                @if($row['unread'] > 0)<x-ui.badge tone="info" :label="$row['unread']" />@endif
            </a>
        @empty
            <x-ui.empty :text="__('ui.no_messages')" icon="fa-comments" />
        @endforelse
    </div>

    {{-- Right pane: the thread --}}
    <div class="card chat-pane-thread">
        @if(optional($group->schoolClass)->name || optional($group->section)->name || optional($group->subject)->name)
            <div style="margin-bottom:.75rem">
                @if(optional($group->schoolClass)->name)<x-ui.badge tone="info" :label="$group->schoolClass->name" />@endif
                @if(optional($group->section)->name)<x-ui.badge tone="info" :label="$group->section->name" />@endif
                @if(optional($group->subject)->name)<x-ui.badge tone="info" :label="$group->subject->name" />@endif
            </div>
        @endif

        {{-- Messages --}}
        <div id="chatGroupMessages" style="margin-bottom:1rem">
            @include('chat::partials.group-messages', ['messages' => $messages, 'hasMore' => $hasMore, 'group' => $group])
        </div>

        {{-- Composer --}}
        @if($canPost)
            <x-form :card="false" :action="route('chat.groups.send', $group)" :files="true" :submit="__('ui.send')">
                <x-form.textarea name="body" :label="__('ui.type_a_message')" rows="2" maxlength="5000" />
                <x-form.file name="attachment" :label="__('ui.file')" />
            </x-form>
        @else
            <p class="muted">{{ __('a9.only_admins_post') }}</p>
        @endif
    </div>
</div>

<script>
    // "Load older messages": fetches the next page of history and prepends
    // it above the current oldest message (see ChatService::groupMessages()'s
    // docblock for why this is paginated rather than loading the full history).
    document.getElementById('chatGroupMessages').addEventListener('click', function (e) {
        var btn = e.target.closest('.chat-load-older');
        if (!btn) return;

        var container = document.getElementById('chatGroupMessages');
        var before = btn.dataset.before;
        var scrollAnchor = btn.parentElement.nextElementSibling;
        btn.disabled = true;
        btn.textContent = '{{ __('ui.loading') }}';

        fetch(btn.dataset.url + '?before=' + encodeURIComponent(before), { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.text(); })
            .then(function (html) {
                var oldButton = btn.parentElement;
                oldButton.remove();
                container.insertAdjacentHTML('afterbegin', html);
                if (scrollAnchor) scrollAnchor.scrollIntoView({ block: 'start' });
            });
    });
</script>
@endsection
