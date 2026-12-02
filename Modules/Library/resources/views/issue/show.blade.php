@extends('layouts.admin')
@section('title', __('ui.issue_return'))

@section('content')
<x-ui.page-head :title="$issue->book?->title ?? '#'.$issue->book_id" :subtitle="__('ui.issue_return')" :back="route('library.issue.index')">
    @if(! $issue->is_returned)
        @can('library.issue')
            <form method="POST" action="{{ route('library.issue.return', $issue) }}" data-confirm="{{ __('a7.confirm_return_book') }}" data-confirm-tone="neutral" data-confirm-ok="{{ __('ui.return') }}">
                @csrf
                <button type="submit" class="btn"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i>{{ __('ui.return') }}</button>
            </form>
            <a href="{{ route('library.issue.edit', $issue) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
        @endcan
    @endif
    @if($issue->fine_collected)
        <a href="{{ route('library.issue.fine-receipt', $issue) }}" class="btn btn-ghost"><i class="fa-solid fa-receipt" aria-hidden="true"></i>{{ __('a7.receipt') }}</a>
    @endif
</x-ui.page-head>

<x-ui.detail>
    <div><dt>{{ __('ui.books') }}</dt><dd>{{ $issue->book?->title ?? '—' }}</dd></div>
    <div><dt>{{ __('a7.borrower') }}</dt><dd>{{ $issue->member?->displayLabel() ?? '—' }}</dd></div>
    <div><dt>{{ __('a7.issued') }}</dt><dd>{{ $issue->issue_date?->format('d M Y') }}</dd></div>
    <div><dt>{{ __('a7.due') }}</dt><dd>{{ $issue->due_date?->format('d M Y') }}</dd></div>
    <div><dt>{{ __('ui.status') }}</dt><dd>
        @if($issue->is_returned)
            <x-ui.badge tone="success" :label="__('a7.returned')" />
        @else
            <x-ui.badge tone="warning" :label="__('a7.not_returned')" />
        @endif
    </dd></div>
    <div><dt>{{ __('a7.return_date') }}</dt><dd>{{ $issue->return_date?->format('d M Y') ?? '—' }}</dd></div>
    <div><dt>{{ $issue->is_returned ? __('a7.fine') : __('a7.fine_today') }}</dt><dd>{{ $fine > 0 ? number_format($fine, 2) : '—' }}</dd></div>
    <div><dt>{{ __('a7.fine_collected') }}</dt><dd>{{ $issue->fine_collected ? ($issue->fine_collected_at?->format('d M Y, h:i A') ?? __('a7.collected')) : '—' }}</dd></div>
    <div><dt>{{ __('a7.issued_by') }}</dt><dd>{{ $issue->issuedBy?->name ?? '—' }}</dd></div>
</x-ui.detail>
@endsection
