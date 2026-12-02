@extends('layouts.admin')
@section('title', __('bc.templates_title'))

@section('content')
<x-ui.page-head :title="__('bc.templates_title')" :subtitle="__('bc.templates_sub')" :back="route('communication.broadcasts.create')">
    @can('communication.notices')
        <form method="POST" action="{{ route('communication.templates.samples') }}" style="display:inline">
            @csrf
            <button class="btn btn-ghost"><i class="fa-solid fa-wand-magic-sparkles" aria-hidden="true"></i>{{ __('bc.add_samples') }}</button>
        </form>
    @endcan
    <x-ui.btn-add :href="route('communication.templates.create')" can="communication.notices" />
</x-ui.page-head>

<x-ui.table :paginator="$templates" search trash selectable
            :bulk="route('communication.templates.bulk')" bulk-can="communication.notices">
    <x-slot:filters>
        <x-form.select name="category" :options="$categories" :value="request('category')" :placeholder="__('bc.all_categories')" />
    </x-slot:filters>

    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th>{{ __('bc.category') }}</th>
        <th>{{ __('bc.message') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($templates as $t)
        <x-ui.tr :loop="$loop" :row="$t">
            <td><div class="ui-cell-title">{{ $t->name }}</div></td>
            <td><x-ui.badge tone="info">{{ $categories[$t->category] ?? $t->category }}</x-ui.badge></td>
            <td>
                <div class="ui-cell-title">{{ $t->title }}</div>
                <div class="ui-cell-sub">{{ \Illuminate\Support\Str::limit($t->body, 90) }}</div>
            </td>
            <td><x-ui.badge :status="$t->is_active ? 'active' : 'inactive'" /></td>
            <td class="ui-actions-cell">
                @if(! $t->trashed())
                    <a class="ui-act is-extra" title="{{ __('bc.use_template') }}" href="{{ route('communication.broadcasts.create', ['template' => $t->id]) }}"><i class="fa-solid fa-paper-plane" aria-hidden="true"></i><span>{{ __('bc.use_template') }}</span></a>
                @endif
                <x-ui.row-actions
                    :view="route('communication.templates.show', $t)" view-can="communication.notices"
                    :edit="route('communication.templates.edit', $t)" edit-can="communication.notices"
                    :delete="route('communication.templates.destroy', $t)" delete-can="communication.notices"
                    :restore="route('communication.templates.restore', $t->id)"
                    :force="route('communication.templates.force', $t->id)"
                    :trashed="$t->trashed()" :name="$t->name" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
