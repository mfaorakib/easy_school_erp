@extends('printing::sheets.layout', ['landscape' => true])

@section('sheet-styles')
    @include('printing::sheets.routine_styles')
@endsection

@section('sheet')
@forelse($pages as $p)
    <div class="page {{ $loop->last ? 'is-last' : '' }}">
        @include('printing::sheets.header', [
            'doc' => __('p2.class_routine_title'),
            'sub' => __('p2.class_section_line', ['class' => $p['class']?->name, 'section' => $p['section']->name]),
        ])
        @if($p['empty'])<div class="note">{{ __('p2.routine_not_set') }}</div>@endif
        @include('printing::sheets.routine_grid', ['periods' => $periods, 'days' => $days, 'cells' => $p['cells'], 'mode' => 'class'])
        @include('printing::sheets.signatures', ['labels' => [__('p2.sign_class_teacher'), __('p2.sign_head_teacher')]])
    </div>
@empty
    <div class="page is-last">
        @include('printing::sheets.header', ['doc' => __('p2.class_routine_title')])
        <div class="empty">{{ __('p2.no_sections') }}</div>
    </div>
@endforelse
@endsection
