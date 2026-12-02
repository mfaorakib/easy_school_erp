@extends('guardianportal::layouts.portal')

@section('title', __('ui.class_routine'))

@section('content')
    @use('Modules\GuardianPortal\Support\PortalFormat', 'F')
    @php $todayName = strtolower(now()->englishDayOfWeek); @endphp

    <x-gp::page-header :title="__('ui.class_routine')" :subtitle="$student->full_name"
                       :back="route('portal.children.show', $student->id)" :back-label="$student->full_name"/>

    @if(is_null($grid) || $grid['entries']->isEmpty())
        <x-gp::card>
            <x-gp::empty-state icon="table-cells" :text="__('ui.no_records')"/>
        </x-gp::card>
    @else
        <x-gp::table class="routine">
            <x-slot:head>
                <th>{{ __('ui.period') }}</th>
                @foreach($grid['days'] as $day)
                    <th @if(strtolower($day) === $todayName) style="color:var(--primary-ink)" @endif>{{ F::weekday($day) }}</th>
                @endforeach
            </x-slot:head>
            @foreach($grid['periods'] as $period)
                <tr>
                    <td data-primary>
                        <strong>{{ $period->name }}</strong>
                        <div class="list-sub num" style="font-weight:500">{{ $period->timeLabel() }}</div>
                    </td>
                    @if($period->is_break)
                        <td colspan="{{ count($grid['days']) }}" data-label="" class="muted" style="text-align:center">
                            <x-gp::badge tone="neutral">{{ __('ui.break') }}</x-gp::badge>
                        </td>
                    @else
                        @foreach($grid['days'] as $day)
                            @php $entry = $grid['entries']->get($period->id.'|'.$day); @endphp
                            <td data-label="{{ F::weekday($day, 'l') }}" @if(strtolower($day) === $todayName) style="background:var(--primary-soft)" @endif>
                                @if(is_null($entry))
                                    <span class="muted">—</span>
                                @else
                                    <strong>{{ $entry->subject?->name }}</strong>
                                    <div class="list-sub">
                                        {{ $entry->teacher?->displayName() }}@if($entry->classroom?->room_no) · {{ $entry->classroom->room_no }}@endif
                                    </div>
                                @endif
                            </td>
                        @endforeach
                    @endif
                </tr>
            @endforeach
        </x-gp::table>
    @endif
@endsection
