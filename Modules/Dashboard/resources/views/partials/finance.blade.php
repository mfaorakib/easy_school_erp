<div class="widget is-wide" data-widget="finance">
  <div class="widget-title">
     <span>{{ __('ui.income_expense') }}</span>
     <div style="display:flex;align-items:center;gap:.6rem">
        <div class="period-toggle" id="financePeriod">
           <button type="button" class="active" data-period="6">6{{ __('ui.months_short') }}</button>
           <button type="button" data-period="12">12{{ __('ui.months_short') }}</button>
        </div>
        <a href="{{ route('accounting.summary') }}">{{ __('ui.view_all') }}</a>
     </div>
  </div>
  <div class="chart-canvas-wrap">
     <canvas id="financeChart"
        data-series="{{ json_encode(['series' => $finance['series']]) }}"
        data-label-income="{{ __('ui.income') }}"
        data-label-expense="{{ __('ui.expense') }}"></canvas>
  </div>
  <div class="mini">
     <div class="box"><b>{{ number_format($finance['income_month'],0) }}</b><small>{{ __('ui.income') }} · {{ __('ui.this_month') }}</small></div>
     <div class="box"><b>{{ number_format($finance['fees_month'],0) }}</b><small>{{ __('ui.fees_collected') }}</small></div>
     <div class="box"><b>{{ number_format($finance['bank_balance'],0) }}</b><small>{{ __('ui.bank_balance') }}</small></div>
  </div>
</div>
