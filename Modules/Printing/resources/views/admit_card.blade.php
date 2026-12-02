@extends('layouts.admin')
@section('title', __('p1.admit_cards'))

{{--
    Admit cards picker: exam + class + section, then tick students on the (paginated) list or
    print the whole section. The ticked rows and the buttons belong to #print-form through form=""
    attributes, so the table's own GET filter form can sit inside the card without nesting forms.
--}}
@section('content')
@php
    $canPrint = $examId && $classId && $sectionId;
    $generate = route('printing.admit_card.generate');
@endphp
<x-ui.page-head :title="__('p1.admit_cards')" :subtitle="__('p1.admit_cards_hint')" :back="route('printing.index')" />

@if($errors->any())
    <div class="alert alert-danger" role="alert">
        @foreach($errors->all() as $message)<div>{{ $message }}</div>@endforeach
    </div>
@endif

@if($info)
    @if($info['schedule_rows'] === 0)
        <div class="alert alert-danger" role="alert">{{ __('p1.admit_picker_no_schedule') }}</div>
    @else
        <div class="alert alert-success" role="status">
            {{ __('p1.admit_picker_ready', ['count' => $info['schedule_rows']]) }}
            {{ $info['has_seat_plan'] ? __('p1.admit_picker_seat_yes') : __('p1.admit_picker_seat_no') }}
        </div>
    @endif
@endif

<form id="print-form" method="POST" action="{{ $generate }}" target="_blank" hidden>
    @csrf
    <input type="hidden" name="exam_id" value="{{ $examId }}">
    <input type="hidden" name="class_id" value="{{ $classId }}">
    <input type="hidden" name="section_id" value="{{ $sectionId }}">
    <input type="hidden" name="per_sheet" value="{{ $perSheet }}">
</form>

<x-ui.table :paginator="$records" search :empty="($classId && $sectionId) ? null : __('ui.select_class_section')">
    <x-slot:filters>
        <x-form.select name="exam_id" :value="$examId" :placeholder="__('ui.exam')" :options="$exams" />
        <x-form.select name="class_id" :value="$classId" :placeholder="__('ui.classes')" :options="$classes" />
        <x-form.select name="section_id" :value="$sectionId" :placeholder="__('ui.sections')" :options="$sections" />
        <x-form.select name="per_sheet" :value="$perSheet" :blank="false" :options="[2 => __('p1.admit_two_per_page'), 1 => __('p1.admit_one_per_page')]" />
    </x-slot:filters>

    @if($canPrint)
        <x-slot:toolbar>
            <button type="submit" form="print-form" class="btn btn-sm"><i class="fa-solid fa-print" aria-hidden="true"></i>{{ __('ui.generate_print') }}</button>
            <button type="submit" form="print-form" formaction="{{ $generate }}?format=pdf" class="btn btn-sm btn-ghost"><i class="fa-solid fa-file-pdf" aria-hidden="true"></i>{{ __('ui.download_pdf') }}</button>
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
@endsection
