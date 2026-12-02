@extends('layouts.admin')
@section('title', __('ui.books'))

@section('content')
<x-ui.page-head :title="$book->title" :subtitle="__('ui.books')" :back="route('library.books.index')">
    <a href="{{ route('library.issue.history', ['book_id' => $book->id]) }}" class="btn btn-ghost"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i>{{ __('ui.book_issue_history') }}</a>
    @can('library.edit')
        <a href="{{ route('library.books.edit', $book) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail>
    <div><dt>{{ __('a7.title') }}</dt><dd>{{ $book->title }}</dd></div>
    <div><dt>{{ __('a7.author') }}</dt><dd>{{ $book->author ?: '—' }}</dd></div>
    <div><dt>{{ __('a7.publisher') }}</dt><dd>{{ $book->publisher ?: '—' }}</dd></div>
    <div><dt>{{ __('a7.isbn') }}</dt><dd>{{ $book->isbn ?: '—' }}</dd></div>
    <div><dt>{{ __('ui.category') }}</dt><dd>{{ $book->category?->name ?? '—' }}</dd></div>
    <div><dt>{{ __('a7.rack') }}</dt><dd>{{ $book->rack ?: '—' }}</dd></div>
    <div><dt>{{ __('ui.quantity') }}</dt><dd>{{ $book->quantity }}</dd></div>
    <div><dt>{{ __('ui.available') }}</dt><dd><x-ui.badge :tone="$book->available > 0 ? 'success' : 'danger'">{{ $book->available }}</x-ui.badge></dd></div>
    <div><dt>{{ __('a7.price') }}</dt><dd>{{ $book->price !== null ? number_format((float) $book->price, 2) : '—' }}</dd></div>
    <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :status="$book->is_active ? 'active' : 'inactive'" /></dd></div>
</x-ui.detail>

<x-ui.table :paginator="$loans" :title="__('a7.loans_of_title')">
    <x-slot:head>
        <th>{{ __('a7.borrower') }}</th>
        <th>{{ __('a7.issued') }}</th>
        <th>{{ __('a7.due') }}</th>
        <th>{{ __('ui.status') }}</th>
    </x-slot:head>
    @foreach($loans as $l)
        <x-ui.tr :loop="$loop" :row="$l">
            <td><div class="ui-cell-title">{{ $l->member?->user?->name ?? '—' }}</div><div class="ui-cell-sub">{{ $l->member?->member_no }}</div></td>
            <td>{{ $l->issue_date?->format('d M Y') }}</td>
            <td>{{ $l->due_date?->format('d M Y') }}</td>
            <td>
                @if($l->is_returned)
                    <x-ui.badge tone="success" :label="__('a7.returned')" />
                @else
                    <x-ui.badge tone="warning" :label="__('a7.not_returned')" />
                @endif
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
