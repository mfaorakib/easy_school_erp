@extends('layouts.admin')
@section('title', __('ui.testimonials'))

@section('content')
<x-ui.page-head :title="$testimonial->name" :subtitle="__('ui.testimonials')" :back="route('builder.testimonials.index')">
    @can('builder.settings.manage')
        <a href="{{ route('builder.testimonials.edit', $testimonial) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail :items="[
    __('ui.name') => $testimonial->name,
    __('a10.designation') => $testimonial->designation,
    __('a10.organization') => $testimonial->organization,
    __('ui.rating') => str_repeat('★', (int) $testimonial->rating),
    __('ui.position') => $testimonial->position,
]">
    <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :status="$testimonial->is_active ? 'active' : 'inactive'" /></dd></div>
    @if($testimonial->photo_path)
        <div><dt>{{ __('a10.photo') }}</dt><dd><img src="{{ \Modules\Builder\Services\BuilderService::media($testimonial->photo_path) }}" alt="" style="width:4rem;height:4rem;object-fit:cover;border-radius:50%"></dd></div>
    @endif
    <div class="is-wide"><dt>{{ __('a10.quote') }}</dt><dd style="font-weight:500;white-space:pre-wrap">{{ $testimonial->quote }}</dd></div>
</x-ui.detail>
@endsection
