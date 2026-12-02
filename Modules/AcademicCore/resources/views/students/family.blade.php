@extends('layouts.admin')
@section('title', __('p10.family_statement').' — '.$student->full_name)

@section('content')
@php
    $money = fn ($v) => $family['currency'].number_format((float) $v, 2);
    $totals = $family['totals'];
    $canCollect = (bool) auth()->user()?->can('fees.collect');
@endphp
<x-ui.page-head :title="__('p10.family_statement')" :subtitle="$family['guardian']?->guardian_name ? __('p10.guardian_of', ['name' => $family['guardian']->guardian_name]) : $student->full_name" :back="route('academic.students.show', $student)">
    <a href="{{ route('academic.students.family.print', $student) }}" class="btn btn-ghost" target="_blank" rel="noopener"><i class="fa-solid fa-print" aria-hidden="true"></i>{{ __('ui.print') }}</a>
    <a href="{{ route('academic.students.family.print', ['student' => $student, 'format' => 'pdf']) }}" class="btn btn-ghost" target="_blank" rel="noopener"><i class="fa-solid fa-file-pdf" aria-hidden="true"></i>PDF</a>
</x-ui.page-head>

@include('academiccore::students.profile.partials._p10-styles')

<div class="card">
    <dl class="p10-family-stats" style="margin:0">
        <div><dt>{{ __('p10.children') }}</dt><dd>{{ count($family['members']) }}</dd></div>
        <div><dt>{{ __('p10.billed') }}</dt><dd>{{ $money($totals['billed']) }}</dd></div>
        <div><dt>{{ __('p10.paid') }}</dt><dd>{{ $money($totals['paid']) }}</dd></div>
        <div class="is-due"><dt>{{ __('p10.family_due') }}</dt><dd>{{ $money($totals['due']) }}</dd></div>
        @if($totals['fines_pending'] > 0)<div><dt>{{ __('p10.fines_pending') }}</dt><dd>{{ $money($totals['fines_pending']) }}</dd></div>@endif
        @if($totals['carried'] > 0)<div><dt>{{ __('p10.carried') }}</dt><dd>{{ $money($totals['carried']) }}</dd></div>@endif
    </dl>
</div>

@foreach($family['members'] as $m)
    @php $s = $m['student']; @endphp
    <x-ui.table :title="$s->full_name.' · '.($m['class'] ?? '—').($m['section'] ? ' · '.$m['section'] : '').' · '.__('ui.roll').' '.($m['roll'] ?? '—')" :per-page="false" :empty="__('p10.no_fees_assigned')">
        <x-slot:toolbar>
            @if($m['status'] !== 'active')<x-ui.badge :tone="$m['status'] === 'graduated' ? 'info' : 'muted'" :label="__('p10.status_'.$m['status'])" />@endif
            @if($m['is_self'])<x-ui.badge tone="info" :label="__('p10.this_student')" />@endif
            @if($canCollect && $m['status'] === 'active')
                <a class="btn btn-sm" href="{{ route('fees.collect.index', ['student_id' => $s->id]) }}"><i class="fa-solid fa-hand-holding-dollar" aria-hidden="true"></i>{{ __('p10.collect_fee') }}</a>
            @endif
        </x-slot:toolbar>
        <x-slot:head>
            <th>{{ __('a1.fee') }}</th>
            <th class="col-num">{{ __('p10.billed') }}</th>
            <th class="col-num">{{ __('p10.paid') }}</th>
            <th class="col-num">{{ __('ui.due') }}</th>
            <th>{{ __('ui.status') }}</th>
        </x-slot:head>
        @foreach($m['lines'] as $line)
            @php $b = $line['balance']; @endphp
            <x-ui.tr :loop="$loop">
                <td>{{ $line['assignment']->master?->type?->name ?? $line['assignment']->master?->group?->name ?? __('p10.tl_fee') }}</td>
                <td class="col-num">{{ $money($b['net']) }}</td>
                <td class="col-num">{{ $money($b['settled']) }}</td>
                <td class="col-num">{{ $money($b['due']) }}</td>
                <td><x-ui.badge :status="$b['status']" /></td>
            </x-ui.tr>
        @endforeach
    </x-ui.table>
    @if(count($m['lines']) > 0)
        <p class="ui-cell-sub" style="margin:.4rem .25rem 1rem;text-align:end">
            {{ __('p10.child_subtotal') }}: <b>{{ __('p10.billed') }} {{ $money($m['billed']) }}</b> · <b>{{ __('p10.paid') }} {{ $money($m['paid']) }}</b> · <b style="color:var(--danger)">{{ __('ui.due') }} {{ $money($m['due']) }}</b>
        </p>
    @endif
@endforeach

<div class="card">
    <p class="ui-cell-sub" style="margin:0">{{ __('p10.family_note') }}</p>
</div>
@endsection
