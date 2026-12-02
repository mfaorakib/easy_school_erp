<div class="widget" data-widget="exam-results">
  <div class="widget-title">
     <span>{{ __('ui.exam_result_distribution') }}</span>
     @can('examination.results.view')
        <a href="{{ route('exam.results.index') }}">{{ __('ui.view_all') }}</a>
     @endcan
  </div>
  @if(empty($examResults['exam']) || $examResults['total'] === 0)
     <p class="dash-empty">{{ __('ui.no_results_yet') }}</p>
  @else
     <div style="color:var(--muted);font-size:.8rem;margin-bottom:.4rem">{{ $examResults['exam']->name }}</div>
     <div class="chart-canvas-wrap" style="height:190px">
        <canvas id="examResultsChart"
           data-labels="{{ json_encode($examResults['labels']) }}"
           data-counts="{{ json_encode($examResults['counts']) }}"></canvas>
     </div>
     <div class="mini">
        <div class="box"><b>{{ $examResults['total'] }}</b><small>{{ __('ui.total_results') }}</small></div>
        <div class="box"><b style="color:var(--success)">{{ $examResults['pass'] }}</b><small>{{ __('ui.pass') }}</small></div>
        <div class="box"><b style="color:var(--danger)">{{ $examResults['fail'] }}</b><small>{{ __('ui.fail') }}</small></div>
     </div>
  @endif
</div>
