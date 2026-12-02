@extends('layouts.admin')
@section('title', __('ui.issue_return'))

@section('content')
<x-ui.page-head :title="__('ui.edit').' — '.($issue->book?->title ?? '#'.$issue->book_id)" :back="route('library.issue.index')" />

<x-ui.detail>
    <div><dt>{{ __('ui.books') }}</dt><dd>{{ $issue->book?->title ?? '—' }}</dd></div>
    <div><dt>{{ __('a7.borrower') }}</dt><dd>{{ $issue->member?->displayLabel() ?? '—' }}</dd></div>
    <div><dt>{{ __('a7.issued') }}</dt><dd>{{ $issue->issue_date?->format('d M Y') }}</dd></div>
</x-ui.detail>

<x-form :action="route('library.issue.update', $issue)" method="PUT" :model="$issue" :cancel="route('library.issue.index')">
    <x-form.section :title="__('a7.editable_details')" :description="__('a7.due_edit_hint')" />
    <x-form.input name="due_date" :label="__('a7.due_date')" type="date" required :min="$issue->issue_date->toDateString()" :max="now()->addYear()->toDateString()" col="4" />
</x-form>
@endsection
