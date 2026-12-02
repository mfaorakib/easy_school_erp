@extends('layouts.admin')
@section('title', __('ui.academic_years'))

@section('content')
<x-ui.page-head :title="($academicYear->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.academic_years')" :back="route('foundation.academic-years.index')" />

<x-form :action="$academicYear->exists ? route('foundation.academic-years.update', $academicYear) : route('foundation.academic-years.store')"
        :method="$academicYear->exists ? 'PUT' : 'POST'" :model="$academicYear" :cancel="route('foundation.academic-years.index')">
    <x-form.input name="title" :label="__('a1.title')" required maxlength="50" col="6" />
    <x-form.input name="year" :label="__('a1.year')" type="number" required min="2000" :max="(int) date('Y') + 5" col="6" />
    <x-form.input name="start_date" :label="__('a1.start_date')" type="date" required min="2000-01-01" max="2100-12-31" col="6" />
    <x-form.input name="end_date" :label="__('a1.end_date')" type="date" required min="2000-01-01" max="2100-12-31" col="6" />

    @unless($academicYear->exists)
        <x-form.select name="copy_from_id" :label="__('a1.year_copy_from')"
                       :options="$years->mapWithKeys(fn ($y) => [$y->id => $y->title.($y->is_active ? ' ('.__('a1.current').')' : '')])->all()"
                       :value="$copyFromId" :placeholder="__('a1.year_start_empty')"
                       :hint="__('a1.year_copy_hint').' '.__('a1.year_inactive_hint')" />
    @endunless
</x-form>
@endsection
