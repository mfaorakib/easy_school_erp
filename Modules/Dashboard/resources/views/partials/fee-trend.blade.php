<div class="widget" data-widget="fee-trend">
    <div class="widget-title">
        <span>{{ __('ui.fee_collection_trend') }}</span>
        <div class="period-toggle" id="feeTrendPeriod">
            <button type="button" class="active" data-period="14">14{{ __('ui.days_short') }}</button>
            <button type="button" data-period="30">30{{ __('ui.days_short') }}</button>
        </div>
    </div>
    <div class="chart-canvas-wrap">
        <canvas id="feeTrendChart"
            data-rows="{{ json_encode($feeCollectionTrend) }}"
            data-label="{{ __('ui.fees_collected') }}"></canvas>
    </div>
</div>
