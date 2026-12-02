@extends('printing::sheets.layout', ['landscape' => true])

@section('sheet-styles')
    @include('printing::sheets.routine_styles')
@endsection

@section('sheet')
@forelse($pages as $p)
    @php
        $t = $p['teacher'];
        $sub = collect([$t->designation?->title, $t->department?->name, $t->staff_no])->filter()->implode(' · ');
    @endphp
    <div class="page {{ $loop->last ? 'is-last' : '' }}">
        @include('printing::sheets.header', [
            'doc' => __('p2.teacher_routine_title').' — '.$t->displayName(),
            'sub' => $sub,
        ])
        @if($loop->last && $truncated)
            <div class="note">{{ __('p2.truncated_note', ['n' => \Modules\Printing\Services\SheetService::CAP]) }}</div>
        @endif
        @if($p['empty'])<div class="note">{{ __('p2.teacher_no_periods') }}</div>@endif
        @include('printing::sheets.routine_grid', ['periods' => $periods, 'days' => $days, 'cells' => $p['cells'], 'mode' => 'teacher'])
        @include('printing::sheets.signatures', ['labels' => [__('p2.sign_teacher'), __('p2.sign_head_teacher')]])
    </div>
@empty
    <div class="page is-last">
        @include('printing::sheets.header', ['doc' => __('p2.teacher_routine_title')])
        <div class="empty">{{ __('p2.no_teachers') }}</div>
    </div>
@endforelse
@endsection
