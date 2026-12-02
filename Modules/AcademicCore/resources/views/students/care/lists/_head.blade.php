{{--
    Page heading of a care list: title, "records of <student>" subtitle, export menu and the Add button.
    $kind = route segment (visits ...), $student = the ?student_id= student or null, $export = filters to carry into the export.
--}}
@php
    $addUrl = $student
        ? route('academic.students.care.'.$kind.'.create', [$student, 'return' => request()->getRequestUri()])
        : route('academic.care.add', ['kind' => $kind, 'return' => request()->getRequestUri()]);
@endphp
<x-ui.page-head :title="__('p9.title_'.$kind)" :subtitle="$student ? $student->full_name.' · '.__('a1.adm_no').' '.$student->admission_no : null"
                :back="$student ? route('academic.students.care.index', $student) : null">
    @if(! empty($exportable))
        @include('partials.export-menu', ['route' => 'academic.care.'.$kind.'.export', 'params' => array_filter(request()->only(['q', 'student_id', 'from', 'to', 'academic_year_id', 'kind', 'level', 'follow_up', 'sent_home', 'pickup', 'emergency', 'confidential']), fn ($v) => is_scalar($v) && $v !== '')])
    @endif
    @if(\Modules\AcademicCore\Support\CareAccess::can('create', $kind))
        <a href="{{ $addUrl }}" class="btn"><i class="fa-solid fa-plus" aria-hidden="true"></i>{{ __('ui.add') }}</a>
    @endif
</x-ui.page-head>
