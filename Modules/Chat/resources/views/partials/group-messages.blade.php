{{--
    Group-message list, shared between the initial page render
    (groups/show.blade.php) and the "Load older messages" AJAX response
    (GroupChatController::older()) — kept in one file so the two never drift.
--}}
@if($hasMore)
    <div style="text-align:center;margin-bottom:10px">
        <button type="button" class="btn btn-ghost btn-sm chat-load-older" data-before="{{ $messages->first()->id ?? '' }}" data-url="{{ route('chat.groups.older', $group) }}">
            {{ __('ui.load_older_messages') }}
        </button>
    </div>
@endif

@forelse($messages as $m)
    @php $mine = $m->sender_id === auth()->id(); @endphp
    <div style="margin-bottom:10px; {{ $mine ? 'text-align:right;' : '' }}">
        <div class="muted" style="font-size:.85em;">
            {{ $mine ? __('ui.you') : optional($m->sender)->name }}
            · {{ $m->created_at->format('d M H:i') }}
        </div>
        @if($m->body)
            <div>{{ $m->body }}</div>
        @endif
        @if($m->message_type === 'file' && $m->attachment_path)
            <div>
                <a href="{{ asset('storage/'.$m->attachment_path) }}"><i class="fa-solid fa-paperclip" aria-hidden="true"></i> {{ $m->attachment_name }}</a>
            </div>
        @endif
    </div>
@empty
    <div class="empty">{{ __('ui.no_messages') }}</div>
@endforelse
