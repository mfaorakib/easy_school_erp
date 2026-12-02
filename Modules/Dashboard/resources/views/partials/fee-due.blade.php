@php
    $segs = [
        ['key' => 'paid',    'value' => $feeDueStatus['paid'],    'color' => '--success', 'label' => __('ui.paid')],
        ['key' => 'partial', 'value' => $feeDueStatus['partial'], 'color' => '--warning', 'label' => __('ui.partial')],
        ['key' => 'unpaid',  'value' => $feeDueStatus['unpaid'],  'color' => '--danger',  'label' => __('ui.unpaid')],
    ];
    $totalAssignments = $feeDueStatus['paid'] + $feeDueStatus['partial'] + $feeDueStatus['unpaid'];
@endphp
<div class="widget" data-widget="fee-due">
  <div class="widget-title">
     <span>{{ __('ui.fee_due_status') }}</span>
     <a href="{{ route('reports.fees.due') }}">{{ __('ui.view_all') }}</a>
  </div>
  @if($totalAssignments > 0)
     <div class="donut-canvas-wrap">
        <canvas id="feeDueDonutChart" data-segments="{{ json_encode($segs) }}"></canvas>
        <div class="donut-canvas-inner"><b>{{ $feeDueStatus['students_with_due'] }}</b><small>{{ __('ui.students_with_due') }}</small></div>
     </div>
     <div class="mini">
        <div class="box"><b>{{ number_format($feeDueStatus['total_due'], 0) }}</b><small>{{ __('ui.total_due') }}</small></div>
        <div class="box"><b>{{ $feeDueStatus['students_with_due'] }}</b><small>{{ __('ui.students_with_due') }}</small></div>
        <div class="box"><b>{{ $feeDueStatus['paid'] }}</b><small>{{ __('ui.paid') }}</small></div>
     </div>
  @else
     <p class="dash-empty">{{ __('ui.no_fee_assignments_yet') }}</p>
  @endif
</div>
