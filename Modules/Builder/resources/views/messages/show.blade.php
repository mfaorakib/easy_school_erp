@extends('layouts.admin')
@section('title', 'Message')

@section('content')
<div class="page-head">
    <h1>{{ $message->type === 'subscribe' ? 'Newsletter subscription' : 'Contact message' }}</h1>
    <a href="{{ route('builder.messages.index') }}" class="btn btn-ghost">{{ __('ui.back') }}</a>
</div>

<div class="card form-full">
    <dl style="display:grid;grid-template-columns:max-content 1fr;gap:.5rem 1.25rem;margin:0">
        <dt style="color:var(--muted)">{{ __('ui.type') }}</dt>
        <dd style="margin:0"><span class="badge">{{ $message->type }}</span></dd>

        @if($message->name)
            <dt style="color:var(--muted)">{{ __('ui.name') }}</dt>
            <dd style="margin:0">{{ $message->name }}</dd>
        @endif

        <dt style="color:var(--muted)">{{ __('ui.email') }}</dt>
        <dd style="margin:0">{{ $message->email }}</dd>

        @if($message->subject)
            <dt style="color:var(--muted)">{{ __('ui.subject') }}</dt>
            <dd style="margin:0"><strong>{{ $message->subject }}</strong></dd>
        @endif

        <dt style="color:var(--muted)">{{ __('ui.date') }}</dt>
        <dd style="margin:0">{{ $message->created_at->format('d M Y, H:i') }}</dd>
    </dl>

    @if($message->body)
        {{-- Printed escaped; pre-wrap keeps the sender's line breaks. --}}
        <div style="margin-top:1.25rem;padding:1rem;border:1px solid var(--border);border-radius:10px;background:var(--surface-2);white-space:pre-wrap;overflow-wrap:anywhere">{{ $message->body }}</div>
    @endif

    <form method="POST" action="{{ route('builder.messages.destroy', $message) }}" style="margin-top:1.25rem" onsubmit="return confirm('{{ __('ui.delete') }}?')">
        @csrf @method('DELETE')<button class="btn btn-sm btn-danger">{{ __('ui.delete') }}</button>
    </form>
</div>
@endsection
