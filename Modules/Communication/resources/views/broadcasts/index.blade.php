@extends('layouts.admin')
@section('title', __('bc.log_title'))

@section('content')
<x-ui.page-head :title="__('bc.log_title')" :subtitle="__('bc.log_sub')">
    <a href="{{ route('communication.broadcasts.create') }}" class="btn"><i class="fa-solid fa-paper-plane" aria-hidden="true"></i>{{ __('bc.send_title') }}</a>
</x-ui.page-head>

<x-ui.table :paginator="$broadcasts" search>
    <x-slot:head>
        <th>{{ __('bc.message') }}</th>
        <th>{{ __('bc.audience') }}</th>
        <th class="col-num">{{ __('bc.reached') }}</th>
        <th>{{ __('bc.sent_by') }}</th>
        <th>{{ __('ui.date') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($broadcasts as $b)
        <x-ui.tr :loop="$loop">
            <td>
                <div class="ui-cell-title">{{ $b->title }}</div>
                <div class="ui-cell-sub">{{ \Illuminate\Support\Str::limit($b->body, 80) }}</div>
            </td>
            <td><x-ui.badge tone="info">{{ __('bc.aud_'.$b->audience) }}</x-ui.badge></td>
            <td class="col-num">{{ $b->recipient_count }} <span class="ui-cell-sub">({{ $b->push_count }} {{ __('bc.on_phone') }})</span></td>
            <td>{{ $b->sender->name ?? '—' }}</td>
            <td>{{ $b->created_at->format('d M Y, H:i') }}</td>
            <td class="ui-actions-cell">
                <x-ui.row-actions :view="route('communication.broadcasts.show', $b)" view-can="communication.notices" :name="$b->title" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
