@extends('layouts.admin')
@section('title', __('a7.issue_items'))

@section('content')
<x-ui.page-head :title="$issue->exists ? __('ui.edit').' — '.($issue->item?->name ?? '#'.$issue->item_id) : __('a7.issue_items')" :back="route('inventory.issue.index')" />

@if($issue->exists)
    <x-ui.detail>
        <div><dt>{{ __('a7.item') }}</dt><dd>{{ $issue->item?->name ?? '—' }}</dd></div>
        <div><dt>{{ __('ui.quantity') }}</dt><dd>{{ $issue->quantity }}</dd></div>
        <div><dt>{{ __('a7.issue_date') }}</dt><dd>{{ $issue->issue_date?->format('d M Y') }}</dd></div>
    </x-ui.detail>
@endif

<x-form :action="$issue->exists ? route('inventory.issue.update', $issue) : route('inventory.issue.store')"
        :method="$issue->exists ? 'PUT' : 'POST'" :model="$issue" :cancel="route('inventory.issue.index')"
        :submit="$issue->exists ? null : __('ui.issue')">
    @if($issue->exists)
        <x-form.section :title="__('a7.editable_details')" :description="__('a7.ledger_locked_hint')" />
    @else
        <x-form.select name="item_id" :label="__('a7.item')" :options="$items" required col="6" />
        <x-form.input name="quantity" :label="__('ui.quantity')" type="number" min="1" max="1000000" step="1" required col="3" />
        <x-form.input name="issue_date" :label="__('a7.issue_date')" type="date" min="2000-01-01" :max="now()->toDateString()" required col="3" />
    @endif
    <x-form.select name="issued_to" :label="__('a7.issued_to')" :options="$users" col="6" />
    <x-form.select name="item_store_id" :label="__('a7.store')" :options="$stores" col="6" />
    <x-form.input name="note" :label="__('ui.notes')" maxlength="255" />
</x-form>
@endsection
