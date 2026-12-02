@extends('layouts.admin')
@section('title', __('a1.promotion_history'))

@section('content')
<x-ui.page-head :title="__('a1.promotion_history')" :back="route('academic.promotion.create')" />

@error('promotion')
    <div class="es-form-errors" role="alert"><strong><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i> {{ $message }}</strong></div>
@enderror

<x-ui.table :paginator="$promotions" :search="__('a1.search_students_ph')">
    <x-slot:head>
        <th>{{ __('ui.student') }}</th>
        <th>{{ __('a1.from') }}</th>
        <th>{{ __('a1.to') }}</th>
        <th>{{ __('ui.result') }}</th>
        <th>{{ __('ui.date') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($promotions as $p)
        @php
            $label = fn ($year, $class, $section) => $class
                ? trim(($years[$year] ?? '').' · '.($classes[$class] ?? '?').' '.($sections[$section] ?? ''), ' ·')
                : null;
            $result = ['P' => ['success', __('a1.passed')], 'F' => ['danger', __('a1.failed')], 'G' => ['info', __('a1.graduated')], 'N' => ['muted', __('a1.no_result')]][$p->result_status] ?? ['muted', $p->result_status];
        @endphp
        <x-ui.tr :loop="$loop" :row="$p">
            <td>
                <div class="ui-cell-title">{{ $p->student?->full_name ?? ($p->student_info['full_name'] ?? '#'.$p->student_id) }}</div>
                <div class="ui-cell-sub">{{ __('a1.adm_no') }} {{ $p->admission_no ?? '—' }}</div>
            </td>
            <td>{{ $label($p->previous_year_id, $p->previous_class_id, $p->previous_section_id) ?? '—' }}</td>
            <td>{{ $label($p->current_year_id, $p->current_class_id, $p->current_section_id) ?? ($p->result_status === 'G' ? __('a1.graduated') : '—') }}</td>
            <td><x-ui.badge :tone="$result[0]" :label="$result[1]" /></td>
            <td>{{ $p->created_at->format('d M Y') }}</td>
            <td class="ui-actions-cell">
                <x-ui.row-actions :view="$p->student ? route('academic.students.show', $p->student_id) : null" view-can="students.view">
                    @can('students.promote')
                        <form method="POST" action="{{ route('academic.promotion.undo', $p) }}"
                              data-confirm="{{ __('a1.undo_confirm') }}" data-confirm-ok="{{ __('a1.undo') }}">
                            @csrf
                            <button type="submit" class="ui-act is-extra" title="{{ __('a1.undo') }}" aria-label="{{ __('a1.undo') }}"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i><span>{{ __('a1.undo') }}</span></button>
                        </form>
                    @endcan
                </x-ui.row-actions>
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
