<div class="widget" data-widget="attendance-trend">
    <div class="widget-title">
        <span>{{ __('ui.attendance_trend') }}</span>
        <div class="period-toggle" id="attendanceTrendPeriod">
            <button type="button" class="active" data-period="7">7{{ __('ui.days_short') }}</button>
            <button type="button" data-period="30">30{{ __('ui.days_short') }}</button>
        </div>
    </div>
    <div class="chart-canvas-wrap">
        <canvas id="attendanceTrendChart"
            data-rows="{{ json_encode($attendanceTrend) }}"
            data-label="{{ __('ui.attendance_rate') }}"></canvas>
    </div>
</div>
