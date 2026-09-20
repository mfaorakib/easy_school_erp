@extends('layouts.admin')
@section('title', __('ui.fixed_assets'))

@section('content')
<div class="page-head"><h1>{{ __('ui.fixed_assets') }}</h1>
    <a href="{{ route('assets.create') }}" class="btn">+ {{ __('ui.register_asset') }}</a></div>

<div class="card">
    <form method="GET" action="{{ route('assets.index') }}" style="display:flex;gap:.5rem;flex-wrap:wrap;align-items:center">
        <select name="category_id" onchange="this.form.submit()">
            <option value="">{{ __('ui.category') }}: {{ __('ui.all') }}</option>
            @foreach($categories as $c)<option value="{{ $c->id }}" {{ (string) $categoryId === (string) $c->id ? 'selected' : '' }}>{{ $c->name }}</option>@endforeach
        </select>
        <select name="status" onchange="this.form.submit()">
            <option value="">{{ __('ui.status') }}: {{ __('ui.all') }}</option>
            <option value="in_use" {{ $status === 'in_use' ? 'selected' : '' }}>{{ __('ui.active') }}</option>
            <option value="under_repair" {{ $status === 'under_repair' ? 'selected' : '' }}>Under Repair</option>
            <option value="disposed" {{ $status === 'disposed' ? 'selected' : '' }}>{{ __('ui.disposed') }}</option>
        </select>
    </form>
</div>

<div class="card">
    @if($assets->isEmpty())
        <div class="empty">{{ __('ui.no_assets') }}</div>
    @else
    <div class="overflow-x-auto">
    <table>
        <thead>
            <tr>
                <th>{{ __('ui.asset_code') }}</th>
                <th>{{ __('ui.name') }}</th>
                <th>{{ __('ui.category') }}</th>
                <th>{{ __('ui.location') }}</th>
                <th>{{ __('ui.purchase_cost') }}</th>
                <th>{{ __('ui.book_value') }}</th>
                <th>{{ __('ui.status') }}</th>
                <th>{{ __('ui.actions') }}</th>
            </tr>
        </thead>
        <tbody>
        @foreach($assets as $a)
            <tr>
                <td><code>{{ $a->asset_code }}</code></td>
                <td><a href="{{ route('assets.show', $a) }}">{{ $a->name }}</a></td>
                <td>{{ $a->category->name ?? '—' }}</td>
                <td>{{ $a->location->name ?? '—' }}</td>
                <td>{{ number_format($a->purchase_cost, 2) }}</td>
                <td>{{ number_format($a->currentBookValue(), 2) }}</td>
                <td><span class="badge">{{ str_replace('_', ' ', $a->status) }}</span></td>
                <td class="actions">
                    <a href="{{ route('assets.edit', $a) }}" class="btn btn-sm btn-ghost">{{ __('ui.edit') }}</a>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
    <div style="margin-top:1rem">{{ $assets->links() }}</div>
    @endif
</div>
@endsection
