@extends('layouts.admin')
@section('title', $asset->name)

@section('content')
<x-ui.page-head :title="$asset->name" :subtitle="$asset->asset_code" :back="route('assets.index')">
    @can('assets.edit')
        <a href="{{ route('assets.edit', $asset) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail>
    <div><dt>{{ __('ui.category') }}</dt><dd>{{ $asset->category?->name ?? '—' }}</dd></div>
    <div><dt>{{ __('ui.location') }}</dt><dd>{{ $asset->location?->name ?? '—' }}</dd></div>
    <div><dt>{{ __('ui.assigned_to') }}</dt><dd>{{ $asset->assignee?->full_name ?? '—' }}</dd></div>
    <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :tone="$asset->status === 'in_use' ? 'success' : ($asset->status === 'under_repair' ? 'warning' : 'danger')" :label="$statuses[$asset->status] ?? $asset->status" /></dd></div>
    <div><dt>{{ __('ui.purchase_date') }}</dt><dd>{{ $asset->purchase_date->format('d M Y') }}</dd></div>
    <div><dt>{{ __('ui.supplier') }}</dt><dd>{{ $asset->supplier ?: '—' }}</dd></div>
    <div><dt>{{ __('ui.purchase_cost') }}</dt><dd>{{ number_format((float) $asset->purchase_cost, 2) }}</dd></div>
    <div><dt>{{ __('ui.salvage_value') }}</dt><dd>{{ number_format((float) $asset->salvage_value, 2) }}</dd></div>
    <div><dt>{{ __('ui.useful_life_years') }}</dt><dd>{{ $asset->useful_life_years }}</dd></div>
    <div><dt>{{ __('a7.annual_depreciation') }}</dt><dd>{{ number_format($asset->annualDepreciation(), 2) }}</dd></div>
    <div><dt>{{ __('a7.accumulated_depreciation') }}</dt><dd>{{ number_format($asset->accumulatedDepreciation(), 2) }}</dd></div>
    <div><dt>{{ __('ui.book_value') }}</dt><dd><strong>{{ number_format($asset->currentBookValue(), 2) }}</strong></dd></div>
    @if($asset->isDisposed())
        <div><dt>{{ __('ui.disposed') }}</dt><dd>{{ $asset->disposed_at?->format('d M Y') ?? '—' }}</dd></div>
        <div class="is-wide"><dt>{{ __('a7.disposal_reason') }}</dt><dd>{{ $asset->disposal_reason ?: '—' }}</dd></div>
    @endif
    <div class="is-wide"><dt>{{ __('ui.notes') }}</dt><dd>{{ $asset->notes ?: '—' }}</dd></div>
</x-ui.detail>

@if(! $asset->isDisposed())
    @can('assets.edit')
        <x-form :action="route('assets.dispose', $asset)" method="PUT" :submit="__('ui.dispose')" :confirm="__('ui.dispose').'?'">
            <x-form.section :title="__('ui.dispose')" :description="__('a7.dispose_hint')" />
            <x-form.input name="disposed_at" :label="__('ui.date')" type="date" :min="$asset->purchase_date->toDateString()" :max="now()->toDateString()" :value="now()->toDateString()" required col="4" />
            <x-form.input name="disposal_reason" :label="__('a7.disposal_reason')" maxlength="255" required col="8" />
        </x-form>
    @endcan
@endif
@endsection
