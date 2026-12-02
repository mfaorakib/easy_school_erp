@extends('layouts.admin')
@section('title', __('a7.issue_items'))

@section('content')
<x-ui.page-head :title="($issue->item?->name ?? '#'.$issue->item_id).' × '.$issue->quantity" :subtitle="__('a7.issue_items')" :back="route('inventory.issue.index')">
    @if(! $issue->is_returned)
        @can('inventory.edit')
            <form method="POST" action="{{ route('inventory.issue.return', $issue) }}" data-confirm="{{ __('a7.confirm_return') }}" data-confirm-tone="neutral" data-confirm-ok="{{ __('ui.return') }}">
                @csrf
                <button type="submit" class="btn"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i>{{ __('ui.return') }}</button>
            </form>
        @endcan
    @endif
    @can('inventory.edit')
        <a href="{{ route('inventory.issue.edit', $issue) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail>
    <div><dt>{{ __('a7.item') }}</dt><dd>{{ $issue->item?->name ?? '—' }}</dd></div>
    <div><dt>{{ __('ui.quantity') }}</dt><dd>{{ $issue->quantity }}</dd></div>
    <div><dt>{{ __('a7.issued_to') }}</dt><dd>{{ $issue->issuedTo?->name ?? '—' }}</dd></div>
    <div><dt>{{ __('a7.store') }}</dt><dd>{{ $issue->store?->name ?? '—' }}</dd></div>
    <div><dt>{{ __('a7.issue_date') }}</dt><dd>{{ $issue->issue_date?->format('d M Y') }}</dd></div>
    <div><dt>{{ __('ui.status') }}</dt><dd>
        @if($issue->is_returned)
            <x-ui.badge tone="success" :label="__('a7.returned')" />
        @else
            <x-ui.badge tone="warning" :label="__('a7.not_returned')" />
        @endif
    </dd></div>
    <div><dt>{{ __('a7.return_date') }}</dt><dd>{{ $issue->return_date?->format('d M Y') ?? '—' }}</dd></div>
    <div><dt>{{ __('a7.issued_by') }}</dt><dd>{{ $issue->issuer?->name ?? '—' }}</dd></div>
    <div class="is-wide"><dt>{{ __('ui.notes') }}</dt><dd>{{ $issue->note ?: '—' }}</dd></div>
</x-ui.detail>
@endsection
