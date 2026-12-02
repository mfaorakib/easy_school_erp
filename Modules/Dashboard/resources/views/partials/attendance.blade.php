@php
    $segs = [
        ['key' => 'present', 'value' => $attendance['present'], 'color' => '--success', 'label' => __('ui.present')],
        ['key' => 'late',    'value' => $attendance['late'],    'color' => '--warning', 'label' => __('ui.late')],
        ['key' => 'half',    'value' => $attendance['half'],    'color' => '--primary', 'label' => __('ui.half_day')],
        ['key' => 'absent',  'value' => $attendance['absent'],  'color' => '--danger',  'label' => __('ui.absent')],
    ];
@endphp
<div class="widget" data-widget="attendance">
  <div class="widget-title"><span>{{ __('ui.todays_attendance') }}</span></div>
  @if($attendance['total'] > 0)
     <div class="donut-canvas-wrap">
        <canvas id="attendanceDonutChart" data-segments="{{ json_encode($segs) }}"></canvas>
        <div class="donut-canvas-inner"><b>{{ $attendance['rate'] }}%</b><small>{{ __('ui.present') }}</small></div>
     </div>
     <div class="mini mini-4">
        <div class="box"><b>{{ $attendance['present'] }}</b><small>{{ __('ui.present') }}</small></div>
        <div class="box"><b>{{ $attendance['absent'] }}</b><small>{{ __('ui.absent') }}</small></div>
        <div class="box"><b>{{ $attendance['late'] }}</b><small>{{ __('ui.late') }}</small></div>
        <div class="box"><b>{{ $attendance['half'] }}</b><small>{{ __('ui.half_day') }}</small></div>
     </div>
  @else
     <p class="dash-empty">{{ __('ui.no_attendance_today') }}</p>
  @endif
</div>
