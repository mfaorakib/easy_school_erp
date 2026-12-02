@extends('layouts.admin')
@section('title', __('ui.messages_inbox'))

@section('content')
<x-ui.page-head :title="$message->type === 'subscribe' ? __('a10.subscription') : __('a10.contact_message')" :subtitle="__('ui.messages_inbox')" :back="route('builder.messages.index')" />

<x-ui.detail :items="[
    __('ui.type') => $message->type === 'subscribe' ? __('a10.subscription') : __('a10.contact_message'),
    __('ui.name') => $message->name,
    __('ui.email') => $message->email,
    __('ui.subject') => $message->subject,
    __('ui.date') => $message->created_at->format('d M Y, H:i'),
]">
    @if($message->body)
        {{-- Printed escaped; pre-wrap keeps the sender's line breaks. --}}
        <div class="is-wide"><dt>{{ __('a10.message') }}</dt><dd style="font-weight:500;white-space:pre-wrap">{{ $message->body }}</dd></div>
    @endif
</x-ui.detail>

@if(! $message->trashed())
    <form method="POST" action="{{ route('builder.messages.destroy', $message) }}" style="margin-top:1rem"
          data-confirm="{{ __('kit.confirm_delete', ['name' => '“'.\Illuminate\Support\Str::limit((string) ($message->subject ?: $message->email), 60).'”']) }}" data-confirm-ok="{{ __('ui.delete') }}">
        @csrf @method('DELETE')
        <button class="btn btn-sm btn-danger"><i class="fa-solid fa-trash" aria-hidden="true"></i>{{ __('ui.delete') }}</button>
    </form>
@endif
@endsection
