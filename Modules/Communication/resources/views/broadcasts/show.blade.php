@extends('layouts.admin')
@section('title', __('bc.log_title'))

@section('content')
<x-ui.page-head :title="$broadcast->title" :subtitle="__('bc.log_title')" :back="route('communication.broadcasts.index')">
    <a href="{{ route('communication.broadcasts.create', ['audience' => $broadcast->audience]) }}" class="btn btn-ghost"><i class="fa-solid fa-paper-plane" aria-hidden="true"></i>{{ __('bc.send_again') }}</a>
</x-ui.page-head>

<div class="card">
    <dl class="ui-dl">
        <div><dt>{{ __('bc.audience') }}</dt><dd>{{ __('bc.aud_'.$broadcast->audience) }}</dd></div>
        <div><dt>{{ __('bc.sent_by') }}</dt><dd>{{ $broadcast->sender->name ?? '—' }}</dd></div>
        <div><dt>{{ __('ui.date') }}</dt><dd>{{ $broadcast->created_at->format('d M Y, H:i') }}</dd></div>
        <div><dt>{{ __('bc.stat_recipients') }}</dt><dd>{{ $broadcast->recipient_count }}</dd></div>
        <div><dt>{{ __('bc.stat_push') }}</dt><dd>{{ $broadcast->push_count }}</dd></div>
        <div><dt>{{ __('bc.stat_no_account') }}</dt><dd>{{ $broadcast->no_account_count }}</dd></div>
        <div class="is-wide"><dt>{{ __('bc.msg_body') }}</dt><dd style="white-space:pre-line">{{ $broadcast->body }}</dd></div>
    </dl>
</div>

<x-ui.table :paginator="$recipients" search :title="__('bc.recipients')">
    <x-slot:head>
        <th>{{ __('bc.person') }}</th>
        <th>{{ __('bc.what_they_got') }}</th>
        <th>{{ __('bc.on_phone') }}</th>
    </x-slot:head>

    @foreach($recipients as $r)
        <x-ui.tr :loop="$loop">
            <td><div class="ui-cell-title">{{ $r->user->name ?? '—' }}</div></td>
            <td>
                <div class="ui-cell-title">{{ $r->title }}</div>
                <div class="ui-cell-sub">{{ $r->body }}</div>
            </td>
            <td><x-ui.badge :tone="$r->has_push ? 'success' : 'muted'">{{ $r->has_push ? __('bc.yes') : __('bc.no') }}</x-ui.badge></td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
