@extends('layouts.admin')
@section('title', __('ui.grades'))

@section('content')
<x-ui.page-head :title="$grade->name" :subtitle="__('ui.grades')" :back="route('exam.grades.index')">
    @can('examination.edit')
        <a href="{{ route('exam.grades.edit', $grade) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

<x-ui.detail :items="[
    __('ui.grade') => $grade->name,
    __('ui.gpa') => number_format($grade->gpa, 2),
    __('a5.mark_from') => (float) $grade->mark_from,
    __('a5.mark_upto') => (float) $grade->mark_upto,
]" />
@endsection
