@extends('layouts.admin')
@section('title', __('ui.academic_years'))

@section('content')
<x-ui.page-head :title="$academicYear->title" :subtitle="__('ui.academic_years')" :back="route('foundation.academic-years.index')">
    @can('settings.manage')
        <a href="{{ route('foundation.academic-years.edit', $academicYear) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail>
    <div><dt>{{ __('a1.title') }}</dt><dd>{{ $academicYear->title }}</dd></div>
    <div><dt>{{ __('a1.year') }}</dt><dd>{{ $academicYear->year }}</dd></div>
    <div><dt>{{ __('a1.start_date') }}</dt><dd>{{ optional($academicYear->start_date)->format('d M Y') }}</dd></div>
    <div><dt>{{ __('a1.end_date') }}</dt><dd>{{ optional($academicYear->end_date)->format('d M Y') }}</dd></div>
    <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :status="$academicYear->is_active ? 'active' : 'inactive'" :label="$academicYear->is_active ? __('ui.active') : __('ui.inactive')" /></dd></div>
    <div><dt>{{ __('a1.year_copied_from') }}</dt><dd>{{ $academicYear->template?->title ?? '—' }}</dd></div>
    <div><dt>{{ __('a1.classes_set_up') }}</dt><dd>{{ $hasStructure ? __('a1.yes') : __('a1.no_classes') }}</dd></div>
    <div><dt>{{ __('a1.has_activity') }}</dt><dd>{{ $inUse ? __('a1.yes') : __('a1.no') }}</dd></div>
</x-ui.detail>

@can('settings.manage')
    @unless($academicYear->is_active)
        <div class="card">
            <form method="POST" action="{{ route('foundation.academic-years.activate', $academicYear) }}"
                  data-confirm="{{ __('a1.year_activate_confirm', ['name' => $academicYear->title]) }}" data-confirm-tone="neutral" data-confirm-ok="{{ __('a1.activate') }}">
                @csrf
                <p class="ui-cell-sub" style="margin:0 0 .75rem">{{ __('a1.year_activate_hint') }}</p>
                <button type="submit" class="btn"><i class="fa-solid fa-power-off" aria-hidden="true"></i>{{ __('a1.activate') }}</button>
            </form>
        </div>
    @endunless

    @if(! $hasStructure && $sources->isNotEmpty())
        <x-form :action="route('foundation.academic-years.copy-structure', $academicYear)" :submit="__('a1.copy_structure')"
                :confirm="__('a1.copy_structure_confirm', ['name' => $academicYear->title])">
            <x-form.section :title="__('a1.copy_structure')" :description="__('a1.year_copy_hint')" />
            <x-form.select name="from_year_id" :label="__('a1.year_copy_from')" :options="$sources->all()" required col="6" />
        </x-form>
    @endif
@endcan
@endsection
