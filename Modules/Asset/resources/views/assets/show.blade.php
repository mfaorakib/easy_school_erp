@extends('layouts.admin')
@section('title', $asset->name)

@section('content')
<div class="page-head"><h1>{{ $asset->name }} <small style="opacity:.6">{{ $asset->asset_code }}</small></h1>
    <div class="actions">
        <a href="{{ route('assets.edit', $asset) }}" class="btn btn-sm btn-ghost">{{ __('ui.edit') }}</a>
        <a href="{{ route('assets.index') }}" class="btn btn-sm btn-ghost">{{ __('ui.back') }}</a>
    </div>
</div>

<div class="card">
    <div class="grid">
        <div><label>{{ __('ui.category') }}</label><div>{{ $asset->category->name ?? '—' }}</div></div>
        <div><label>{{ __('ui.location') }}</label><div>{{ $asset->location->name ?? '—' }}</div></div>
        <div><label>{{ __('ui.assigned_to') }}</label><div>{{ $asset->assignee->full_name ?? '—' }}</div></div>
        <div><label>{{ __('ui.status') }}</label><div><span class="badge">{{ str_replace('_', ' ', $asset->status) }}</span></div></div>
        <div><label>{{ __('ui.purchase_date') }}</label><div>{{ $asset->purchase_date->format('Y-m-d') }}</div></div>
        <div><label>{{ __('ui.supplier') }}</label><div>{{ $asset->supplier ?? '—' }}</div></div>
        <div><label>{{ __('ui.purchase_cost') }}</label><div>{{ number_format($asset->purchase_cost, 2) }}</div></div>
        <div><label>{{ __('ui.salvage_value') }}</label><div>{{ number_format($asset->salvage_value, 2) }}</div></div>
        <div><label>{{ __('ui.useful_life_years') }}</label><div>{{ $asset->useful_life_years }}</div></div>
        <div><label>Annual Depreciation</label><div>{{ number_format($asset->annualDepreciation(), 2) }}</div></div>
        <div><label>Accumulated Depreciation</label><div>{{ number_format($asset->accumulatedDepreciation(), 2) }}</div></div>
        <div><label>{{ __('ui.book_value') }}</label><div><strong>{{ number_format($asset->currentBookValue(), 2) }}</strong></div></div>
    </div>
    @if($asset->notes)
        <div style="margin-top:1rem"><label>{{ __('ui.notes') }}</label><div>{{ $asset->notes }}</div></div>
    @endif
</div>

@if($asset->isDisposed())
    <div class="card">
        <strong>{{ __('ui.disposed') }}</strong> — {{ optional($asset->disposed_at)->format('Y-m-d') }}
        <div>{{ $asset->disposal_reason }}</div>
    </div>
@else
    <div class="card form-full">
        <h3 style="margin-top:0">{{ __('ui.dispose') }}</h3>
        <form method="POST" action="{{ route('assets.dispose', $asset) }}">
            @csrf @method('PUT')
            <label>Date *</label>
            <input type="date" name="disposed_at" value="{{ date('Y-m-d') }}" required>
            <label>Reason *</label>
            <input name="disposal_reason" required>
            <div style="margin-top:1rem"><button class="btn btn-danger" onclick="return confirm('{{ __('ui.dispose') }}?')">{{ __('ui.dispose') }}</button></div>
        </form>
    </div>
@endif
@endsection
