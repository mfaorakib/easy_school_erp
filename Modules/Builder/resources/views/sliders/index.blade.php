@extends('layouts.admin')
@section('title', __('ui.sliders'))

@section('content')
<x-ui.page-head :title="__('ui.sliders')">
    <a href="{{ url('/') }}" target="_blank" rel="noopener" class="btn btn-ghost"><i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i>{{ __('ui.view_site') }}</a>
    <x-ui.btn-add :href="route('builder.sliders.create')" can="builder.settings.manage" />
</x-ui.page-head>

<x-ui.table :paginator="$sliders" search trash selectable
            :bulk="route('builder.sliders.bulk')" bulk-can="builder.settings.manage">
    <x-slot:filters>
        <x-form.select name="status" :options="['active' => __('ui.active'), 'inactive' => __('ui.inactive')]" :value="request('status')" :placeholder="__('a10.all_statuses')" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.image') }}</th>
        <th>{{ __('a10.title') }}</th>
        <th>{{ __('ui.link') }}</th>
        <th class="col-num">{{ __('ui.position') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($sliders as $slider)
        <x-ui.tr :loop="$loop" :row="$slider">
            <td>
                @if($slider->image_path)
                    <img src="{{ \Modules\Builder\Services\BuilderService::media($slider->image_path) }}" alt="" loading="lazy" style="width:4rem;height:2.5rem;object-fit:cover;border-radius:.4rem">
                @else — @endif
            </td>
            <td>
                <div class="ui-cell-title">{{ $slider->title ?: '—' }}</div>
                @if($slider->subtitle)<div class="ui-cell-sub">{{ \Illuminate\Support\Str::limit($slider->subtitle, 80) }}</div>@endif
            </td>
            <td style="overflow-wrap:anywhere">{{ $slider->link_url ?: '—' }}</td>
            <td class="col-num">{{ $slider->position }}</td>
            <td><x-ui.badge :status="$slider->is_active ? 'active' : 'inactive'" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('builder.sliders.show', $slider)"
                    :edit="route('builder.sliders.edit', $slider)"
                    :delete="route('builder.sliders.destroy', $slider)"
                    :restore="route('builder.sliders.restore', $slider->id)"
                    :force="route('builder.sliders.force', $slider->id)"
                    :trashed="$slider->trashed()" :name="$slider->title ?: $slider->subtitle ?: '#'.$slider->id" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
