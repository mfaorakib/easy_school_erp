{{--
    Direct-message list, shared between the initial page render
    (conversation.blade.php) and the "Load older messages" AJAX response
    (ChatController::older()) — kept in one file so the two never drift.
--}}
@if($hasMore)
    <div style="text-align:center;margin-bottom:.75rem">
        <button type="button" class="btn btn-ghost btn-sm chat-load-older" data-before="{{ $messages->first()->id ?? '' }}" data-url="{{ route('chat.older', $user) }}">
            {{ __('ui.load_older_messages') }}
        </button>
    </div>
@endif

@if($messages->isEmpty())
    <div class="empty">{{ __('ui.no_messages') }}</div>
@else
    @foreach($messages as $m)
        @php $mine = $m->sender_id === auth()->id(); @endphp
        <div style="text-align:{{ $mine ? 'right' : 'left' }}">
            <div style="display:inline-block;max-width:75%;text-align:left;padding:.5rem .75rem;border-radius:.5rem;background:{{ $mine ? 'rgba(59,130,246,.12)' : 'rgba(0,0,0,.05)' }}">
                @if($mine)
                    <span class="badge">{{ __('ui.you') }}</span>
                @endif
                @if($m->replyTo)
                    <div class="text-muted" style="border-left:3px solid rgba(0,0,0,.15);padding-left:.5rem;margin:.25rem 0;font-size:.85em;font-style:italic">
                        {{ \Illuminate\Support\Str::limit($m->replyTo->body, 60) }}
                    </div>
                @endif
                @if($m->message_type === 'file')
                    <div><a href="{{ asset('storage/'.$m->attachment_path) }}"><i class="fa-solid fa-paperclip" aria-hidden="true"></i> {{ $m->attachment_name }}</a></div>
                @endif
                @if(!empty($m->body))
                    <div>{{ $m->body }}</div>
                @endif
                <div class="text-muted" style="font-size:.72em;margin-top:.2rem">{{ $m->created_at->format('d M H:i') }}</div>
            </div>
        </div>
    @endforeach
@endif
