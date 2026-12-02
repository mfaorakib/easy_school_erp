@php
    $segs = [
        ['key' => 'present', 'value' => $staffAttendance['present'], 'color' => '--success', 'label' => __('ui.present')],
        ['key' => 'late',    'value' => $staffAttendance['late'],    'color' => '--warning', 'label' => __('ui.late')],
        ['key' => 'half',    'value' => $staffAttendance['half'],    'color' => '--primary', 'label' => __('ui.half_day')],
        ['key' => 'absent',  'value' => $staffAttendance['absent'],  'color' => '--danger',  'label' => __('ui.absent')],
    ];
@endphp
<div class="widget" data-widget="staff-attendance">
  <div class="widget-title">
     <span>{{ __('ui.staff_attendance_today') }}</span>
     @can('attendance.staff.view')
        <a href="{{ route('attendance.staff.index') }}">{{ __('ui.view_all') }}</a>
     @endcan
  </div>
  @if($staffAttendance['total'] > 0)
     <div class="donut-canvas-wrap">
        <canvas id="staffAttendanceDonutChart" data-segments="{{ json_encode($segs) }}"></canvas>
        <div class="donut-canvas-inner"><b>{{ $staffAttendance['rate'] }}%</b><small>{{ __('ui.present') }}</small></div>
     </div>
     <div class="mini mini-4">
        <div class="box"><b>{{ $staffAttendance['present'] }}</b><small>{{ __('ui.present') }}</small></div>
        <div class="box"><b>{{ $staffAttendance['absent'] }}</b><small>{{ __('ui.absent') }}</small></div>
        <div class="box"><b>{{ $staffAttendance['late'] }}</b><small>{{ __('ui.late') }}</small></div>
        <div class="box"><b>{{ $staffAttendance['half'] }}</b><small>{{ __('ui.half_day') }}</small></div>
     </div>
  @else
     <p class="dash-empty">{{ __('ui.no_attendance_today') }}</p>
  @endif
</div>
