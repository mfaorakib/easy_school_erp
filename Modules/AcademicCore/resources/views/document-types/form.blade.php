@extends('layouts.admin')
@section('title', __('ui.document_types'))

@section('content')
<x-ui.page-head :title="($documentType->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.document_types')" :back="route('academic.document-types.index')" />

<x-form :action="$documentType->exists ? route('academic.document-types.update', $documentType) : route('academic.document-types.store')"
        :method="$documentType->exists ? 'PUT' : 'POST'" :model="$documentType" :cancel="route('academic.document-types.index')">
    <x-form.input name="name" :label="__('ui.name')" required maxlength="120" col="8" />
    <x-form.input name="sort_order" type="number" :label="__('a1.sort_order')" min="0" max="9999" :value="old('sort_order', $documentType->sort_order ?? 0)" col="4" />
    <x-form.checkbox name="is_required" :label="__('ui.required')" :hint="__('a1.doc_required_hint')" col="6" />
    <x-form.checkbox name="is_active" :label="__('ui.active')" :checked="$documentType->exists ? $documentType->is_active : true" col="6" />
</x-form>
@endsection
