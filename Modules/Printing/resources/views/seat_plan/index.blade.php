@extends('layouts.admin')
@section('title', __('ui.seat_plan'))

@section('content')
<x-ui.page-head :title="__('ui.seat_plan')" :back="route('printing.index')" />

<x-ui.table :paginator="$exams" search :empty="__('a6.no_exams')">
    <x-slot:head>
        <th>{{ __('ui.exam') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($exams as $exam)
        @php $hasPlan = in_array($exam->id, $planned, true); @endphp
        <x-ui.tr :loop="$loop" :row="$exam">
            <td>
                <div class="ui-cell-title">{{ $exam->name }}</div>
                @if($exam->type)<div class="ui-cell-sub">{{ $exam->type->name }}</div>@endif
            </td>
            <td>
                @if($hasPlan)
                    <x-ui.badge tone="success" :label="__('a6.seat_plan_ready')" />
                @else
                    <x-ui.badge tone="muted" :label="__('a6.seat_plan_missing')" />
                @endif
            </td>
            <td class="ui-actions-cell">
                @if($hasPlan)
                    <x-ui.row-actions :view="route('printing.seat_plan.all', $exam)" view-can="printing.use">
                        <a class="ui-act is-extra" href="{{ route('printing.seat_plan.all', $exam) }}" target="_blank" rel="noopener" title="{{ __('ui.print_all_rooms') }}"><i class="fa-solid fa-print" aria-hidden="true"></i><span>{{ __('ui.print_all_rooms') }}</span></a>
                    </x-ui.row-actions>
                @else
                    <span class="ui-cell-sub">—</span>
                @endif
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
