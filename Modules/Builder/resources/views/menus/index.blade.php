@extends('layouts.admin')
@section('title', __('ui.menus'))

@section('content')
<x-ui.page-head :title="__('ui.menus')" :subtitle="__('a10.menus_hint')">
    <a class="btn btn-ghost" href="{{ url('/') }}" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i>{{ __('ui.view_site') }}</a>
    <x-ui.btn-add :href="route('builder.menus.create', request()->only('menu'))" :label="__('ui.add_item')" can="builder.settings.manage" />
</x-ui.page-head>

<x-ui.table :paginator="$items" search trash selectable
            :bulk="route('builder.menus.bulk')" bulk-can="builder.settings.manage">
    <x-slot:filters>
        <x-form.select name="menu" :options="['header' => __('ui.header'), 'footer' => __('ui.footer')]" :value="request('menu')" :placeholder="__('a10.all_menus')" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.label') }}</th>
        <th>{{ __('a10.menu') }}</th>
        <th>{{ __('ui.link') }}</th>
        <th>{{ __('a10.new_tab') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($items as $item)
        @php $problem = $item->trashed() ? null : $item->problem(); @endphp
        <x-ui.tr :loop="$loop" :row="$item">
            <td><div class="ui-cell-title">{{ $item->parent_id ? '↳ ' : '' }}{{ $item->label }}</div></td>
            <td><x-ui.badge tone="info">{{ $item->menu?->location === 'footer' ? __('ui.footer') : __('ui.header') }}</x-ui.badge></td>
            <td style="overflow-wrap:anywhere">
                {{ $item->pageAny && ! $item->pageAny->trashed() ? '↗ '.$item->pageAny->title : ($item->url ?: '—') }}
                @if($problem)<div class="ui-cell-sub" style="color:var(--warning)">⚠ {{ $problem }} — {{ __('a10.not_shown') }}</div>@endif
            </td>
            <td>{{ $item->open_new_tab ? __('a10.yes') : '—' }}</td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('builder.menus.show', $item)"
                    :edit="route('builder.menus.edit', $item)"
                    :delete="route('builder.menus.destroy', $item)"
                    :restore="route('builder.menus.restore', $item->id)"
                    :force="route('builder.menus.force', $item->id)"
                    :trashed="$item->trashed()" :name="$item->label">
                    @unless($item->trashed())
                        @foreach(['up' => 'fa-arrow-up', 'down' => 'fa-arrow-down'] as $dir => $icon)
                            <form method="POST" action="{{ route('builder.menus.items.move', $item) }}">
                                @csrf
                                <input type="hidden" name="direction" value="{{ $dir }}">
                                <button type="submit" class="ui-act is-extra" title="{{ __('ui.move_'.$dir) }}" aria-label="{{ __('ui.move_'.$dir) }}"><i class="fa-solid {{ $icon }}" aria-hidden="true"></i><span>{{ __('ui.move_'.$dir) }}</span></button>
                            </form>
                        @endforeach
                    @endunless
                </x-ui.row-actions>
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
