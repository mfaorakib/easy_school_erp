@extends('layouts.admin')
@section('title', __('ui.sliders'))

@section('content')
<x-ui.page-head :title="$slider->title ?: ($slider->subtitle ?: '#'.$slider->id)" :subtitle="__('ui.sliders')" :back="route('builder.sliders.index')">
    @can('builder.settings.manage')
        <a href="{{ route('builder.sliders.edit', $slider) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail :items="[
    __('a10.title') => $slider->title,
    __('a10.subtitle') => $slider->subtitle,
    __('a10.link_url') => $slider->link_url,
    __('a10.link_label') => $slider->link_label,
    __('ui.position') => $slider->position,
]">
    <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :status="$slider->is_active ? 'active' : 'inactive'" /></dd></div>
    @if($slider->image_path)
        <div class="is-wide"><dt>{{ __('ui.image') }}</dt>
            <dd><img src="{{ \Modules\Builder\Services\BuilderService::media($slider->image_path) }}" alt="" style="max-width:100%;max-height:16rem;border-radius:.6rem"></dd></div>
    @endif
</x-ui.detail>
@endsection
