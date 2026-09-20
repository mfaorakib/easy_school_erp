@extends('layouts.admin')
@section('title', __('ui.fixed_assets'))

@section('content')
<div class="page-head"><h1>{{ $asset->exists ? __('ui.edit') : __('ui.register_asset') }}</h1>
    <a href="{{ route('assets.index') }}" class="btn btn-ghost">{{ __('ui.back') }}</a></div>

<div class="card form-full">
    <form method="POST" action="{{ $asset->exists ? route('assets.update', $asset) : route('assets.store') }}">
        @csrf @if($asset->exists) @method('PUT') @endif
        <div class="grid">
            <div><label>{{ __('ui.name') }} *</label>
                <input name="name" value="{{ old('name', $asset->name) }}" required>
                @error('name')<small class="badge btn-danger">{{ $message }}</small>@enderror
            </div>
            <div><label>{{ __('ui.category') }} *</label>
                <select name="asset_category_id" required>
                    <option value="">—</option>
                    @foreach($categories as $c)<option value="{{ $c->id }}" {{ old('asset_category_id', $asset->asset_category_id) == $c->id ? 'selected' : '' }}>{{ $c->name }}</option>@endforeach
                </select>
                @error('asset_category_id')<small class="badge btn-danger">{{ $message }}</small>@enderror
            </div>
            <div><label>{{ __('ui.location') }}</label>
                <select name="asset_location_id">
                    <option value="">—</option>
                    @foreach($locations as $l)<option value="{{ $l->id }}" {{ old('asset_location_id', $asset->asset_location_id) == $l->id ? 'selected' : '' }}>{{ $l->name }}</option>@endforeach
                </select>
                @error('asset_location_id')<small class="badge btn-danger">{{ $message }}</small>@enderror
            </div>
            <div><label>{{ __('ui.assigned_to') }}</label>
                <select name="assigned_to">
                    <option value="">—</option>
                    @foreach($staff as $s)<option value="{{ $s->id }}" {{ old('assigned_to', $asset->assigned_to) == $s->id ? 'selected' : '' }}>{{ $s->full_name }}</option>@endforeach
                </select>
                @error('assigned_to')<small class="badge btn-danger">{{ $message }}</small>@enderror
            </div>
            <div><label>{{ __('ui.purchase_date') }} *</label>
                <input type="date" name="purchase_date" value="{{ old('purchase_date', optional($asset->purchase_date)->format('Y-m-d') ?: date('Y-m-d')) }}" required>
                @error('purchase_date')<small class="badge btn-danger">{{ $message }}</small>@enderror
            </div>
            <div><label>{{ __('ui.purchase_cost') }} *</label>
                <input type="number" step="0.01" min="0" name="purchase_cost" value="{{ old('purchase_cost', $asset->purchase_cost) }}" required>
                @error('purchase_cost')<small class="badge btn-danger">{{ $message }}</small>@enderror
            </div>
            <div><label>{{ __('ui.salvage_value') }}</label>
                <input type="number" step="0.01" min="0" name="salvage_value" value="{{ old('salvage_value', $asset->salvage_value ?? 0) }}">
                @error('salvage_value')<small class="badge btn-danger">{{ $message }}</small>@enderror
            </div>
            <div><label>{{ __('ui.useful_life_years') }} *</label>
                <input type="number" min="1" max="100" name="useful_life_years" value="{{ old('useful_life_years', $asset->useful_life_years ?? 5) }}" required>
                @error('useful_life_years')<small class="badge btn-danger">{{ $message }}</small>@enderror
            </div>
            <div><label>{{ __('ui.supplier') }}</label>
                <input name="supplier" value="{{ old('supplier', $asset->supplier) }}">
                @error('supplier')<small class="badge btn-danger">{{ $message }}</small>@enderror
            </div>
            <div><label>{{ __('ui.status') }} *</label>
                <select name="status" required>
                    @foreach(['in_use' => __('ui.active'), 'under_repair' => 'Under Repair', 'disposed' => __('ui.disposed')] as $val => $label)
                        <option value="{{ $val }}" {{ old('status', $asset->status ?? 'in_use') == $val ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
                @error('status')<small class="badge btn-danger">{{ $message }}</small>@enderror
            </div>
            <div style="grid-column:1/-1"><label>{{ __('ui.notes') }}</label>
                <textarea name="notes" rows="3">{{ old('notes', $asset->notes) }}</textarea>
                @error('notes')<small class="badge btn-danger">{{ $message }}</small>@enderror
            </div>
        </div>
        <div style="margin-top:1.25rem"><button class="btn">{{ $asset->exists ? __('ui.update') : __('ui.create') }}</button></div>
    </form>
</div>
@endsection
