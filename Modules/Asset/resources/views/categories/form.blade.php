@extends('layouts.admin')
@section('title', __('ui.asset_categories'))

@section('content')
<div class="page-head"><h1>{{ $category->exists ? __('ui.edit') : __('ui.add') }} — {{ __('ui.asset_categories') }}</h1>
    <a href="{{ route('assets.categories.index') }}" class="btn btn-ghost">{{ __('ui.back') }}</a></div>
<div class="card form-full">
    <form method="POST" action="{{ $category->exists ? route('assets.categories.update', $category) : route('assets.categories.store') }}">
        @csrf @if($category->exists) @method('PUT') @endif
        <label>{{ __('ui.name') }} *</label>
        <input name="name" value="{{ old('name', $category->name) }}" required>
        <label style="display:flex;align-items:center;gap:.4rem;margin-top:.75rem">
            <input type="checkbox" name="is_active" value="1" {{ old('is_active', $category->is_active ?? true) ? 'checked' : '' }}>
            {{ __('ui.active') }}
        </label>
        <div style="margin-top:1.25rem"><button class="btn">{{ $category->exists ? __('ui.update') : __('ui.create') }}</button></div>
    </form>
</div>
@endsection
