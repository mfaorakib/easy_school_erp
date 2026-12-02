{{--
    The "pick a class and section, tick students, print their documents" screen shared by the
    marksheet, progress card and fee statement.

    Needs: $records (paginator of StudentRecord), $classes, $sections, $classId, $sectionId,
           $generateRoute (POST url), optionally $exams + $examId (marksheets are per exam).

    The ticked rows and the print buttons belong to #print-form through form="" attributes, so
    the table's own filter form can sit inside the card without nesting forms.
--}}
@php
    $needsExam = isset($exams);
    $ready = $classId && $sectionId && (! $needsExam || ! empty($examId));
@endphp

<form id="print-form" method="POST" action="{{ $generateRoute }}" target="_blank" hidden>
    @csrf
    @if($needsExam)<input type="hidden" name="exam_id" value="{{ $examId }}">@endif
    <input type="hidden" name="class_id" value="{{ $classId }}">
    <input type="hidden" name="section_id" value="{{ $sectionId }}">
</form>

<x-ui.table :paginator="$records" search :empty="($classId && $sectionId) ? null : __('ui.select_class_section')">
    <x-slot:filters>
        @if($needsExam)
            <x-form.select name="exam_id" :value="$examId" :placeholder="__('ui.exam')" :options="$exams" />
        @endif
        <x-form.select name="class_id" :value="$classId" :placeholder="__('ui.classes')" :options="$classes" />
        <x-form.select name="section_id" :value="$sectionId" :placeholder="__('ui.sections')" :options="$sections" />
    </x-slot:filters>

    @if($ready)
        <x-slot:toolbar>
            <button type="submit" form="print-form" class="btn btn-sm"><i class="fa-solid fa-print" aria-hidden="true"></i>{{ __('ui.generate_print') }}</button>
            <button type="submit" form="print-form" formaction="{{ $generateRoute }}?format=pdf" class="btn btn-sm btn-ghost"><i class="fa-solid fa-file-pdf" aria-hidden="true"></i>{{ __('ui.download_pdf') }}</button>
            <button type="submit" form="print-form" name="all" value="1" class="btn btn-sm btn-ghost"><i class="fa-solid fa-users" aria-hidden="true"></i>{{ __('a6.print_whole_section') }}</button>
        </x-slot:toolbar>
    @endif

    <x-slot:head>
        <th class="col-check"><input type="checkbox" data-check-all aria-label="{{ __('kit.select_all') }}"></th>
        <th class="col-num">{{ __('a6.roll') }}</th>
        <th>{{ __('ui.name') }}</th>
        <th>{{ __('a6.admission') }}</th>
    </x-slot:head>

    @foreach($records as $r)
        <x-ui.tr :loop="$loop" :id="$r->student_id" :trashed="false">
            <td class="col-check" data-label="">
                <input type="checkbox" data-check-row form="print-form" name="holder_ids[]" value="{{ $r->student_id }}" aria-label="{{ __('kit.select_row') }}">
            </td>
            <td class="col-num">{{ $r->roll_no }}</td>
            <td><div class="ui-cell-title">{{ $r->student?->full_name ?? '—' }}</div></td>
            <td>{{ $r->student?->admission_no ?? '—' }}</td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
