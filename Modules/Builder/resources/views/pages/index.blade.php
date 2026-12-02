@extends('layouts.admin')
@section('title', __('ui.pages'))

@section('content')
<x-ui.page-head :title="__('ui.pages')">
    <a href="{{ url('/') }}" target="_blank" rel="noopener" class="btn btn-ghost"><i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i>{{ __('ui.view_site') }}</a>
    <x-ui.btn-add :href="route('builder.pages.create')" can="builder.pages.create" />
</x-ui.page-head>

<x-ui.table :paginator="$pages" search trash selectable
            :bulk="route('builder.pages.bulk')" bulk-can="builder.pages.delete">
    <x-slot:filters>
        <x-form.select name="status" :options="['published' => __('ui.published'), 'draft' => __('a10.draft')]" :value="request('status')" :placeholder="__('a10.all_statuses')" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.page_title') }}</th>
        <th>{{ __('ui.slug') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-num">{{ __('ui.blocks') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($pages as $page)
        <x-ui.tr :loop="$loop" :row="$page">
            <td><div class="ui-cell-title">{{ $page->title }}</div></td>
            <td><code>{{ $page->is_home ? '/' : '/p/'.$page->slug }}</code></td>
            <td>
                @if($page->is_home)<x-ui.badge tone="info">{{ __('ui.home_page') }}</x-ui.badge>@endif
                <x-ui.badge :tone="$page->is_published ? 'success' : 'warning'">{{ $page->is_published ? __('ui.published') : __('a10.draft') }}</x-ui.badge>
            </td>
            <td class="col-num">{{ $page->blocks_count }}</td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('builder.pages.show', $page)" view-can="builder.pages.view"
                    :edit="route('builder.pages.edit', $page)" edit-can="builder.pages.edit"
                    :delete="route('builder.pages.destroy', $page)" delete-can="builder.pages.delete"
                    :restore="route('builder.pages.restore', $page->id)"
                    :force="route('builder.pages.force', $page->id)"
                    :trashed="$page->trashed()" :name="$page->title">
                    @unless($page->trashed())
                        @can('builder.pages.view')
                            <a href="{{ route('builder.blocks.index', $page) }}" class="ui-act is-extra" title="{{ __('ui.blocks') }}" aria-label="{{ __('ui.blocks') }}"><i class="fa-solid fa-table-cells-large" aria-hidden="true"></i><span>{{ __('ui.blocks') }}</span></a>
                        @endcan
                        @if(! $page->is_home)
                            @can('builder.pages.edit')
                                <form method="POST" action="{{ route('builder.pages.home', $page) }}">
                                    @csrf
                                    <button type="submit" class="ui-act is-extra" title="{{ __('ui.set_home') }}" aria-label="{{ __('ui.set_home') }}"><i class="fa-solid fa-house" aria-hidden="true"></i><span>{{ __('ui.set_home') }}</span></button>
                                </form>
                            @endcan
                        @endif
                    @endunless
                </x-ui.row-actions>
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
