@php $rows = $studentsByClass ?? []; @endphp
<div class="widget" data-widget="students-by-class">
    <div class="widget-title"><span>{{ __('ui.students_by_class') }}</span></div>
    @if(empty($rows))
        <p class="dash-empty">{{ __('ui.no_classes_yet') }}</p>
    @else
        <div class="chart-canvas-wrap" style="height:{{ max(160, count($rows) * 34) }}px">
            <canvas id="studentsByClassChart" data-rows="{{ json_encode($rows) }}"></canvas>
        </div>
    @endif
</div>
