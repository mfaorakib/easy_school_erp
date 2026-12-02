@extends('layouts.admin')
@section('title', __('ui.book_issue_history'))

@section('content')
<x-ui.page-head :title="__('ui.book_issue_history')" :back="route('library.issue.index')" />

<x-ui.table :paginator="$issues" search trash>
    <x-slot:filters>
        <x-form.select name="member_type" :options="['student' => __('a7.student'), 'staff' => __('a7.staff')]" :value="$memberType" :placeholder="__('a7.member_type').': '.__('ui.all')" />
        <x-form.select name="class_id" :options="$classes" :value="$classId" :placeholder="__('ui.classes')" />
        <x-form.select name="section_id" :options="$sections" :value="$sectionId" :placeholder="__('ui.sections')" />
        <x-form.input name="staff_search" :value="$staffSearch" :placeholder="__('a7.staff_search_short')" />
        <x-form.select name="book_id" :options="$books" :value="$bookId" :placeholder="__('ui.books')" />
        <x-form.select name="status" :options="['open' => __('a7.not_returned'), 'returned' => __('a7.returned')]" :value="$status" :placeholder="__('ui.status').': '.__('ui.all')" />
        <x-form.input type="date" name="from" :value="$from" :title="__('ui.from_date')" />
        <x-form.input type="date" name="to" :value="$to" :title="__('ui.to_date')" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.books') }}</th>
        <th>{{ __('a7.borrower') }}</th>
        <th>{{ __('a7.issued') }}</th>
        <th>{{ __('a7.due') }}</th>
        <th>{{ __('a7.returned') }}</th>
        <th>{{ __('a7.fine') }}</th>
        <th>{{ __('a7.issued_by') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($issues as $issue)
        <x-ui.tr :loop="$loop" :row="$issue">
            <td><div class="ui-cell-title">{{ $issue->book?->title ?? '—' }}</div></td>
            <td>{{ $issue->member?->displayLabel() ?? '—' }}</td>
            <td>{{ $issue->issue_date?->format('d M Y') }}</td>
            <td>{{ $issue->due_date?->format('d M Y') }}</td>
            <td>
                @if($issue->is_returned)
                    {{ $issue->return_date?->format('d M Y') ?? '—' }}
                @else
                    <x-ui.badge tone="warning" :label="__('a7.not_returned')" />
                @endif
            </td>
            <td>
                @if($issue->fine > 0)
                    <x-ui.badge tone="danger" :label="number_format((float) $issue->fine, 2)" />
                    @if($issue->is_returned && $issue->fine_collected)
                        <x-ui.badge tone="success" :label="__('a7.collected')" />
                    @endif
                @else
                    —
                @endif
            </td>
            <td>{{ $issue->issuedBy?->name ?? '—' }}</td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('library.issue.show', $issue)" view-can="library.view"
                    :edit="$issue->is_returned ? null : route('library.issue.edit', $issue)" edit-can="library.issue"
                    :delete="route('library.issue.destroy', $issue)" delete-can="library.delete"
                    :restore="route('library.issue.restore', $issue->id)"
                    :force="route('library.issue.force', $issue->id)"
                    :trashed="$issue->trashed()" :name="($issue->book?->title ?? '#'.$issue->book_id).' → '.($issue->member?->user?->name ?? '#'.$issue->library_member_id)">
                    @if(! $issue->trashed() && $issue->is_returned && $issue->fine > 0)
                        @can('library.issue')
                            @if($issue->fine_collected)
                                <a href="{{ route('library.issue.fine-receipt', $issue) }}" class="ui-act is-extra" title="{{ __('a7.receipt') }}" aria-label="{{ __('a7.receipt') }}"><i class="fa-solid fa-receipt" aria-hidden="true"></i><span>{{ __('a7.receipt') }}</span></a>
                            @else
                                <form method="POST" action="{{ route('library.issue.collect-fine', $issue) }}" data-confirm="{{ __('a7.confirm_collect_fine', ['amount' => number_format((float) $issue->fine, 2)]) }}" data-confirm-tone="neutral" data-confirm-ok="{{ __('a7.collect_fine') }}">
                                    @csrf
                                    <button type="submit" class="ui-act is-extra" title="{{ __('a7.collect_fine') }}" aria-label="{{ __('a7.collect_fine') }}"><i class="fa-solid fa-coins" aria-hidden="true"></i><span>{{ __('a7.collect_fine') }}</span></button>
                                </form>
                            @endif
                        @endcan
                    @endif
                </x-ui.row-actions>
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
