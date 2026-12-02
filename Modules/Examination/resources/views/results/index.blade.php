@extends('layouts.admin')
@section('title', __('ui.results'))

@section('content')
<x-ui.page-head :title="__('ui.results')">
    <a href="{{ route('exam.tabulationSheet.index') }}" class="btn btn-ghost"><i class="fa-solid fa-table" aria-hidden="true"></i>{{ __('ui.tabulation_sheet') }}</a>
</x-ui.page-head>

{{-- Computing results is a publish-level action: only offered to users who hold it (a teacher
     can enter marks and read results, but the server refuses the compute with a 403). --}}
@if($examId && $classId && $sectionId)
    @can('examination.results.publish')
    <x-form :action="route('exam.results.compute')" :submit="__('ui.compute')">
        <input type="hidden" name="exam_id" value="{{ $examId }}">
        <input type="hidden" name="class_id" value="{{ $classId }}">
        <input type="hidden" name="section_id" value="{{ $sectionId }}">
        @if(session('missing_marks'))
            <x-form.checkbox name="force" :label="__('ui.compute_anyway')" :value="1" :checked="false" :unchecked="null" />
        @else
            <p class="ui-head-sub" style="grid-column:1/-1;margin:0">{{ __('a5.compute_hint') }}</p>
        @endif
    </x-form>
    @endcan
@endif

<x-ui.table :paginator="$results" search :empty="($examId && $classId && $sectionId) ? __('a5.no_results_yet') : __('a5.pick_exam_class_section')">
    <x-slot:filters>
        <x-form.select name="exam_id" :options="$exams->pluck('name', 'id')" :value="$examId" :placeholder="__('ui.exams')" />
        <x-form.select name="class_id" :options="$classes->pluck('name', 'id')" :value="$classId" :placeholder="__('ui.classes')" />
        <x-form.select name="section_id" :options="$sections->pluck('name', 'id')" :value="$sectionId" :placeholder="__('ui.sections')" />
    </x-slot:filters>
    <x-slot:head>
        <th class="col-num">{{ __('ui.position') }}</th>
        <th>{{ __('ui.name') }}</th>
        <th class="col-num">{{ __('ui.total') }}</th>
        <th class="col-num">{{ __('ui.gpa') }}</th>
        <th>{{ __('ui.grade') }}</th>
        <th>{{ __('ui.result') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($results as $r)
        <x-ui.tr :loop="$loop" :row="$r">
            <td class="col-num">{{ $r->position }}</td>
            <td><div class="ui-cell-title">{{ $r->student?->full_name ?? '—' }}</div></td>
            <td class="col-num">{{ 0 + $r->total_marks }} / {{ 0 + $r->total_full_mark }}</td>
            <td class="col-num">{{ number_format($r->gpa, 2) }}</td>
            <td><x-ui.badge tone="info">{{ $r->grade ?? '—' }}</x-ui.badge></td>
            <td><x-ui.badge :tone="$r->is_pass ? 'success' : 'danger'">{{ $r->is_pass ? __('ui.pass') : __('ui.fail') }}</x-ui.badge></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions :view="route('exam.progressReport.show', [$examId, $r])" view-can="examination.results.view" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
