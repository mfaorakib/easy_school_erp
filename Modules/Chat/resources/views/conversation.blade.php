@extends('layouts.admin')
@section('title', $user->name)

@section('content')
<style>
    /* Thread list beside the conversation on a wide screen; stacked (conversation first) on a phone. */
    .chat-split{display:grid;grid-template-columns:minmax(0,18rem) minmax(0,1fr);gap:1rem;align-items:start}
    .chat-split .chat-pane-list{display:flex;flex-direction:column;gap:.25rem}
    .chat-split .chat-pane-list a{display:flex;justify-content:space-between;align-items:center;gap:.75rem;padding:.55rem .7rem;border-radius:10px;text-decoration:none;min-height:44px}
    .chat-split .chat-pane-list a.is-on{font-weight:700;background:var(--surface-2)}
    .chat-split .chat-pane-list .chat-preview{display:block;font-size:.85em;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
    @media (max-width:820px){ .chat-split{grid-template-columns:minmax(0,1fr)} .chat-split .chat-pane-thread{order:-1} }
</style>

<x-ui.page-head :title="$user->name" :subtitle="__('ui.messages')" :back="route('chat.index')" />

<div class="chat-split">
    {{-- Thread list --}}
    <div class="card chat-pane-list">
        @forelse($threads as $thread)
            <a href="{{ route('chat.show', $thread['user']) }}" class="{{ $thread['user']->id === $user->id ? 'is-on' : '' }}">
                <span style="min-width:0">
                    <strong style="display:block">{{ $thread['user']->name }}</strong>
                    <span class="text-muted chat-preview">
                        @if($thread['last']->message_type === 'file')
                            <i class="fa-solid fa-paperclip" aria-hidden="true"></i> {{ $thread['last']->attachment_name }}
                        @else
                            {{ \Illuminate\Support\Str::limit($thread['last']->body, 40) }}
                        @endif
                    </span>
                </span>
                @if($thread['unread'] > 0)<x-ui.badge tone="info" :label="$thread['unread']" />@endif
            </a>
        @empty
            <x-ui.empty :text="__('ui.no_messages')" icon="fa-comments" />
        @endforelse
    </div>

    {{-- Conversation --}}
    <div class="card chat-pane-thread">
        <div id="chatMessages" style="display:flex;flex-direction:column;gap:.6rem;margin-bottom:1rem">
            @include('chat::partials.messages', ['messages' => $messages, 'hasMore' => $hasMore, 'user' => $user])
        </div>

        {{-- Composer --}}
        <x-form :card="false" :action="route('chat.send', $user)" :files="true" :submit="__('ui.send')">
            <x-form.textarea name="body" :label="__('ui.type_a_message')" rows="2" maxlength="5000" />
            <x-form.file name="attachment" :label="__('ui.file')" />
        </x-form>
    </div>
</div>

<script>
    // "Load older messages": fetches the next page of history and prepends
    // it above the current oldest message, instead of loading the whole
    // thread up front (see ChatService::conversation()'s docblock).
    document.getElementById('chatMessages').addEventListener('click', function (e) {
        var btn = e.target.closest('.chat-load-older');
        if (!btn) return;

        var container = document.getElementById('chatMessages');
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
