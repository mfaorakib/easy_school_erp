@extends('layouts.admin')
@section('title', __('ui.asset_locations'))

@section('content')
<div class="page-head"><h1>{{ $location->exists ? __('ui.edit') : __('ui.add') }} — {{ __('ui.asset_locations') }}</h1>
    <a href="{{ route('assets.locations.index') }}" class="btn btn-ghost">{{ __('ui.back') }}</a></div>
<div class="card form-full">
    <form method="POST" action="{{ $location->exists ? route('assets.locations.update', $location) : route('assets.locations.store') }}">
        @csrf @if($location->exists) @method('PUT') @endif
        <label>{{ __('ui.name') }} *</label>
        <input name="name" value="{{ old('name', $location->name) }}" required>
        <label style="display:flex;align-items:center;gap:.4rem;margin-top:.75rem">
            <input type="checkbox" name="is_active" value="1" {{ old('is_active', $location->is_active ?? true) ? 'checked' : '' }}>
            {{ __('ui.active') }}
        </label>
        <div style="margin-top:1.25rem"><button class="btn">{{ $location->exists ? __('ui.update') : __('ui.create') }}</button></div>
    </form>
</div>
@endsection
