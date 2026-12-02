@extends('layouts.admin')
@section('title', __('ui.menus'))

@section('content')
<x-ui.page-head :title="($item->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.menus')" :back="route('builder.menus.index')" />

<x-form :action="$item->exists ? route('builder.menus.update', $item) : route('builder.menus.store')"
        :method="$item->exists ? 'PUT' : 'POST'" :model="$item" :cancel="route('builder.menus.index')">
    @if($item->exists)
        <x-form.input name="label" :label="__('ui.label')" required maxlength="120" col="8" />
        <div class="es-field col-4">
            <label>{{ __('a10.menu') }}</label>
            <div><x-ui.badge tone="info">{{ $currentMenu?->location === 'footer' ? __('ui.footer') : __('ui.header') }}</x-ui.badge></div>
        </div>
    @else
        <x-form.select name="menu" :label="__('a10.menu')" :options="['header' => __('ui.header'), 'footer' => __('ui.footer')]"
                       :value="old('menu', $currentMenu?->location ?? request('menu', 'header'))" :blank="false" required col="4" />
        <x-form.input name="label" :label="__('ui.label')" required maxlength="120" col="8" />
    @endif

    <x-form.section :title="__('a10.where_to')" :description="__('a10.page_or_url')" />
    <x-form.select name="page_id" :label="__('ui.pages')" col="6" :placeholder="'— '.__('a10.use_url').' —'">
        <option value="">— {{ __('a10.use_url') }} —</option>
        @foreach($pages as $p)
            @php $current = (int) old('page_id', $item->page_id) === (int) $p->id; @endphp
            <option value="{{ $p->id }}" @selected($current) @disabled(! $p->is_published && ! $current)>{{ $p->title }}{{ $p->is_published ? '' : ' ('.__('a10.draft').')' }}</option>
        @endforeach
    </x-form.select>
    <x-form.input name="url" :label="__('ui.link')" maxlength="255" placeholder="/p/slug, https://… , mailto: , tel: , #anchor" col="6" />

    <x-form.select name="parent_id" :label="__('a10.parent')" :options="$parents" col="6" :disabled="$hasChildren"
                   :placeholder="'— '.__('a10.top_level').' —'" :hint="$hasChildren ? __('a10.has_sub_items') : __('a10.parent_hint')" />
    <x-form.checkbox name="open_new_tab" :label="__('a10.new_tab')" col="6" />
</x-form>
@endsection
