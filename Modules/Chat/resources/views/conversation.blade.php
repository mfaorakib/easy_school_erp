@extends('layouts.admin')
@section('title', $user->name)

@section('content')
<div class="page-head">
    <h1>{{ __('ui.messages') }}</h1>
    <a href="{{ route('chat.index') }}" class="btn btn-sm btn-ghost">{{ __('ui.back') }}</a>
</div>

<div style="display:flex;gap:1rem;flex-wrap:wrap;align-items:flex-start">

    {{-- Thread list --}}
    <div class="card" style="min-width:260px;flex:0 0 260px">
        @if($threads->isEmpty())
            <div class="empty">{{ __('ui.no_messages') }}</div>
        @else
            @foreach($threads as $thread)
                <a href="{{ route('chat.show', $thread['user']) }}"
                   style="display:flex;justify-content:space-between;align-items:center;gap:.75rem;padding:.6rem .25rem;border-bottom:1px solid rgba(0,0,0,.06);text-decoration:none;{{ $thread['user']->id === $user->id ? 'font-weight:600' : '' }}">
                    <span style="min-width:0">
                        <strong style="display:block">{{ $thread['user']->name }}</strong>
                        <span class="text-muted" style="display:block;font-size:.85em;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">
                            @if($thread['last']->message_type === 'file')
                                <i class="fa-solid fa-paperclip" aria-hidden="true"></i> {{ $thread['last']->attachment_name }}
                            @else
                                {{ \Illuminate\Support\Str::limit($thread['last']->body, 40) }}
                            @endif
                        </span>
                    </span>
                    @if($thread['unread'] > 0)
                        <span class="badge">{{ $thread['unread'] }}</span>
                    @endif
                </a>
            @endforeach
        @endif
    </div>

    {{-- Conversation --}}
    <div class="card" style="flex:1;min-width:280px">
        <div class="page-head"><h1>{{ $user->name }}</h1></div>

        <div id="chatMessages" style="display:flex;flex-direction:column;gap:.6rem;margin-bottom:1rem">
            @include('chat::partials.messages', ['messages' => $messages, 'hasMore' => $hasMore, 'user' => $user])
        </div>

        {{-- Composer --}}
        <form method="POST" action="{{ route('chat.send', $user) }}" enctype="multipart/form-data">
            @csrf
            <div>
                <textarea name="body" rows="2" placeholder="{{ __('ui.type_a_message') }}">{{ old('body') }}</textarea>
                @error('body')<div class="text-danger" style="font-size:.85em">{{ $message }}</div>@enderror
                @error('recipient')<div class="text-danger" style="font-size:.85em">{{ $message }}</div>@enderror
            </div>
            <div style="display:flex;gap:.75rem;align-items:center;margin-top:.5rem;flex-wrap:wrap">
                <input type="file" name="attachment">
                <button class="btn" type="submit">{{ __('ui.send') }}</button>
            </div>
            @error('attachment')<div class="text-danger" style="font-size:.85em">{{ $message }}</div>@enderror
        </form>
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
