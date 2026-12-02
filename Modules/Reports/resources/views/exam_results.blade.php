@extends('layouts.admin')
@section('title', __('ui.exam_result_report'))

@section('content')
<x-ui.page-head :title="__('ui.exam_result_report')">
    @if($results !== null)
        @include('reports::partials.export', ['route' => 'reports.exam.results.export', 'params' => ['exam_id' => $examId, 'class_id' => $classId, 'section_id' => $sectionId]])
    @endif
</x-ui.page-head>

<x-ui.table :paginator="$rows" :search="__('a4.rep_student_search_ph')"
            :empty="$results === null ? __('a4.rep_select_exam') : __('a4.rep_no_results')">
    <x-slot:filters>
        <x-form.select name="exam_id" :options="$exams" :value="$examId" :placeholder="__('ui.exams').': '.__('a4.choose')" />
        <x-form.select name="class_id" :options="$classes" :value="$classId" :placeholder="__('ui.classes').': '.__('a4.choose')" />
        <x-form.select name="section_id" :options="$sections" :value="$sectionId" :placeholder="__('ui.sections').': '.__('a4.choose')" />
    </x-slot:filters>
    <x-slot:head>
        <th class="col-num">{{ __('ui.rank') }}</th>
        <th>{{ __('ui.student') }}</th>
        <th class="col-num">{{ __('a4.marks') }}</th>
        <th class="col-num">{{ __('ui.gpa') }}</th>
        <th>{{ __('ui.grade') }}</th>
        <th>{{ __('a4.result') }}</th>
    </x-slot:head>
    @foreach($rows as $r)
        <x-ui.tr :loop="$loop">
            <td class="col-num">{{ $r->position }}</td>
            <td><div class="ui-cell-title">{{ optional($r->student)->full_name ?? '—' }}</div></td>
            <td class="col-num">{{ $r->total_marks }} / {{ $r->total_full_mark }}</td>
            <td class="col-num">{{ $r->gpa }}</td>
            <td><x-ui.badge tone="info" :label="$r->grade ?: '—'" /></td>
            <td><x-ui.badge :tone="$r->is_pass ? 'success' : 'danger'" :label="$r->is_pass ? __('ui.pass') : __('ui.fail')" /></td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
