@extends('layouts.admin')
@section('title', __('a7.fine_receipt'))

@section('content')
<style>@media print{.page-head a,.btn,.sidebar,header,.topbar,.no-print{display:none}}</style>

<x-ui.page-head :title="__('a7.fine_receipt')" :back="route('library.issue.history')">
    <button type="button" class="btn" onclick="window.print()"><i class="fa-solid fa-print" aria-hidden="true"></i>{{ __('a7.print') }}</button>
</x-ui.page-head>

<x-ui.detail>
    <div><dt>{{ __('a7.borrower') }}</dt><dd>{{ $issue->member->displayLabel() }}</dd></div>
    <div><dt>{{ __('ui.books') }}</dt><dd>{{ optional($issue->book)->title }}</dd></div>
    <div><dt>{{ __('a7.issued') }}</dt><dd>{{ $issue->issue_date->format('d M Y') }}</dd></div>
    <div><dt>{{ __('a7.due') }}</dt><dd>{{ $issue->due_date->format('d M Y') }}</dd></div>
    <div><dt>{{ __('a7.returned') }}</dt><dd>{{ $issue->return_date?->format('d M Y') ?? '—' }}</dd></div>
    <div><dt>{{ __('a7.fine_amount') }}</dt><dd><strong>{{ number_format((float) $issue->fine, 2) }}</strong></dd></div>
    <div><dt>{{ __('a7.collected_on') }}</dt><dd>{{ $issue->fine_collected_at?->format('d M Y, h:i A') ?? '—' }}</dd></div>
</x-ui.detail>
@endsection
