@extends('staffportal::layouts.portal')

@section('title', __('ui.my_attendance'))

@section('content')
    <x-gp::page-header :title="__('ui.my_attendance')" :subtitle="$from->format('d M Y').' — '.$to->format('d M Y')"
                       :back="route('staffportal.dashboard')" :back-label="__('ui.gp_home')"/>

    <x-gp::card>
        <form method="GET" action="{{ route('staffportal.attendance.index') }}">
            <div class="form-grid">
                <x-gp::field name="from" type="date" :label="__('ui.from')" :value="$from->format('Y-m-d')" max="{{ date('Y-m-d') }}"/>
                <x-gp::field name="to" type="date" :label="__('ui.to')" :value="$to->format('Y-m-d')" max="{{ date('Y-m-d') }}"/>
            </div>
            <div class="form-actions">
                <x-gp::button type="submit" icon="filter">{{ __('ui.filter') }}</x-gp::button>
            </div>
        </form>
    </x-gp::card>

    @if($summary->isNotEmpty())
        <div class="grid-stats">
            @foreach($summary as $row)
                <x-gp::stat :label="$row['label']" :value="$row['count']" icon="calendar-day"
                            :tone="in_array($row['status']->value, ['P', 'L', 'F'], true) ? 'success' : 'danger'"/>
            @endforeach
        </div>
    @endif

    @if($records->isEmpty())
        <x-gp::card>
            <x-gp::empty-state icon="calendar-xmark" :text="__('ui.no_records')"/>
        </x-gp::card>
    @else
        <x-gp::table>
            <x-slot:head>
                <th>#</th>
                <th>{{ __('ui.date') }}</th>
                <th>{{ __('ui.status') }}</th>
                <th>{{ __('a2.note') }}</th>
            </x-slot:head>
            @foreach($records as $record)
                <tr>
                    <td data-label="#" class="num">{{ $records->firstItem() + $loop->index }}</td>
                    <td data-primary>{{ $record->date->format('d M Y') }}</td>
                    <td data-label="{{ __('ui.status') }}">
                        <x-gp::badge :tone="in_array($record->status?->value, ['P', 'L', 'F'], true) ? 'success' : 'danger'" :dot="true">{{ $record->status?->label() }}</x-gp::badge>
                    </td>
                    <td data-label="{{ __('a2.note') }}">{{ $record->note ?: '—' }}</td>
                </tr>
            @endforeach
        </x-gp::table>
        <x-gp::pagination :paginator="$records"/>
    @endif
@endsection
