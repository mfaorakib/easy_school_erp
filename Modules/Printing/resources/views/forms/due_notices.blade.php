@extends('layouts.admin')
@section('title', __('p2.due_notices_title'))

@section('content')
@php
    $ready = (bool) ($classId || $sectionId);
    $scopeLine = $classId
        ? ($sectionId ? __('p2.scope_section') : __('p2.scope_class'))
        : __('p2.scope_all', ['n' => $cap]);
@endphp
<x-ui.page-head :title="__('p2.due_notices_title')" :subtitle="__('p2.due_notices_help')" :back="route('printing.index')" />

{{-- The ticked rows, the options below and the print buttons all belong to this form through form="print-form",
     so the table's own filter form can sit inside the card without nesting forms. --}}
<form id="print-form" method="POST" action="{{ route('printing.due_notices.generate') }}" target="_blank" hidden>
    @csrf
    <input type="hidden" name="class_id" value="{{ $classId }}">
    <input type="hidden" name="section_id" value="{{ $sectionId }}">
</form>

@if($errors->any())
    <div class="es-form-errors" role="alert">
        <strong><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i> {{ __('kit.fix_errors') }}</strong>
        <ul>@foreach(array_slice($errors->all(), 0, 6) as $m)<li>{{ $m }}</li>@endforeach</ul>
    </div>
@endif

<div class="card form-full" style="margin-bottom:1rem">
    <div class="es-form-grid">
        <x-form.input type="date" name="due_by" :label="__('p2.pay_by')" :hint="__('p2.pay_by_hint')" form="print-form" :min="date('Y-m-d')" :max="date('Y-m-d', strtotime('+2 years'))" col="4" />
        <x-form.input type="number" name="min_due" :label="__('p2.min_due')" :hint="__('p2.min_due_hint')" form="print-form" min="0" max="99999999" step="0.01" placeholder="0" col="4" />
        <x-form.radio name="layout" :label="__('p2.layout')" :options="['1' => __('p2.layout_1'), '3' => __('p2.layout_3')]" value="1" form="print-form" col="4" />
    </div>
</div>

<x-ui.table :paginator="$records" search :empty="$ready ? null : __('p2.pick_class_for_notices')">
    <x-slot:filters>
        <x-form.select name="class_id" :value="$classId" :placeholder="__('p2.all_classes')" :options="$classes" />
        <x-form.select name="section_id" :value="$sectionId" :placeholder="__('p2.all_sections_filter')" :options="$sections" />
    </x-slot:filters>

    <x-slot:toolbar>
        @if($ready)
            <button type="submit" form="print-form" class="btn btn-sm"><i class="fa-solid fa-print" aria-hidden="true"></i>{{ __('p2.print_selected') }}</button>
            <button type="submit" form="print-form" formaction="{{ route('printing.due_notices.generate') }}?format=pdf" class="btn btn-sm btn-ghost"><i class="fa-solid fa-file-pdf" aria-hidden="true"></i>{{ __('p2.download_pdf') }}</button>
        @endif
        <button type="submit" form="print-form" name="all" value="1" class="btn btn-sm btn-ghost" title="{{ $scopeLine }}"><i class="fa-solid fa-users" aria-hidden="true"></i>{{ __('p2.print_all_owing') }}</button>
    </x-slot:toolbar>

    <x-slot:head>
        <th class="col-check"><input type="checkbox" data-check-all aria-label="{{ __('kit.select_all') }}"></th>
        <th class="col-num">{{ __('p2.col_roll') }}</th>
        <th>{{ __('p2.student') }}</th>
        <th>{{ __('p2.col_admission_no') }}</th>
        <th class="col-num">{{ __('p2.total_due') }}</th>
    </x-slot:head>

    @foreach($records as $r)
        @php $due = (float) ($dues[$r->student_id] ?? 0); @endphp
        <x-ui.tr :loop="$loop" :id="$r->student_id" :trashed="false">
            <td class="col-check" data-label="">
                <input type="checkbox" data-check-row form="print-form" name="holder_ids[]" value="{{ $r->student_id }}" aria-label="{{ __('kit.select_row') }}">
            </td>
            <td class="col-num">{{ $r->roll_no }}</td>
            <td><div class="ui-cell-title">{{ $r->student?->full_name ?? '—' }}</div></td>
            <td>{{ $r->student?->admission_no ?? '—' }}</td>
            <td class="col-num">
                @if($due > 0)<b style="color:var(--danger)">{{ number_format($due, 2) }}</b>@else<span style="color:var(--muted)">—</span>@endif
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>

<p class="es-hint" style="margin-top:.75rem">{{ __('p2.due_notices_skip_note') }} {{ $scopeLine }}</p>
@endsection
