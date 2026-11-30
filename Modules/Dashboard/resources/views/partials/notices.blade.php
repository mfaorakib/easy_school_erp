<div class="widget">
  <div class="widget-title">
     <span>{{ __('ui.notice_board') }}</span>
     {{-- Managing notices needs communication.notices; everyone else may still read the board. --}}
     @can('communication.notices')
        <a href="{{ route('communication.notices.index') }}">{{ __('ui.view_all') }}</a>
     @elsecan('communication.view')
        <a href="{{ route('communication.board.index') }}">{{ __('ui.view_all') }}</a>
     @endcan
  </div>
  <ul class="feed">
    @forelse($notices as $notice)
       <li>{{ $notice->title }} <span class="t">{{ optional($notice->notice_date)->format('d M') }}</span></li>
    @empty
       <li class="dash-empty">No notices.</li>
    @endforelse
  </ul>
</div>
