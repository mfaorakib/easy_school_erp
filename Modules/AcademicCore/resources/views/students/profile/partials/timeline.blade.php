{{--
    Student profile > timeline: everything that happened to the student, newest first.

        @include('academiccore::students.profile.partials.timeline', ['student' => $student])

    Takes $student. Optional: $perPage (default 15), $timeline (a StudentTimelineService::for() paginator).
    Its own query parameters are all prefixed tl_ (tl_type, tl_year, tl_from, tl_to, tl_page), so it can
    sit on a page that has filters of its own; the form keeps every other parameter of the page.
    What each event shows follows the viewer's permissions (see StudentTimelineService).
--}}
@php
    $service = app(\Modules\AcademicCore\Services\StudentTimelineService::class);
    $filters = \Modules\AcademicCore\Services\StudentTimelineService::filtersFrom(request()->query());
    $timeline = $timeline ?? $service->for($student, $filters, (int) ($perPage ?? 15), auth()->user());
    $timeline->fragment('timeline');
    $types = \Modules\AcademicCore\Services\StudentTimelineService::typeOptions();
    $years = $service->yearOptions();
    $carry = collect(request()->query())->except(['tl_type', 'tl_year', 'tl_from', 'tl_to', 'tl_page'])->filter(fn ($v) => is_scalar($v));
    $filtered = collect($filters)->filter(fn ($v) => $v !== null && $v !== '')->isNotEmpty();
    $printQuery = request()->only(['tl_type', 'tl_year', 'tl_from', 'tl_to']);
    $month = null;
@endphp
@include('academiccore::students.profile.partials._p10-styles')

<div class="card" id="timeline">
    <div class="p10-tl-head">
        <h2><i class="fa-solid fa-timeline" aria-hidden="true"></i> {{ __('p10.timeline_title') }} <span class="ui-count">{{ number_format($timeline->total()) }}</span></h2>
        <div class="sp-actions" style="display:flex;gap:.5rem;flex-wrap:wrap">
            <a class="btn btn-sm btn-ghost" href="{{ route('academic.students.timeline.print', ['student' => $student] + $printQuery) }}" target="_blank" rel="noopener"><i class="fa-solid fa-print" aria-hidden="true"></i>{{ __('p10.print_history') }}</a>
            <a class="btn btn-sm btn-ghost" href="{{ route('academic.students.timeline.print', ['student' => $student, 'format' => 'pdf'] + $printQuery) }}" target="_blank" rel="noopener"><i class="fa-solid fa-file-pdf" aria-hidden="true"></i>PDF</a>
        </div>
    </div>

    <form method="GET" action="{{ url()->current() }}#timeline" class="p10-tl-filters" data-auto-submit>
        @foreach($carry as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
        <div>
            <label for="tl-type">{{ __('p10.filter_type') }}</label>
            <x-form.select name="tl_type" id="tl-type" :options="$types" :value="is_string($filters['type']) ? $filters['type'] : null" :placeholder="__('p10.all_types')" />
        </div>
        <div>
            <label for="tl-year">{{ __('p10.filter_year') }}</label>
            <x-form.select name="tl_year" id="tl-year" :options="$years" :value="$filters['year']" :placeholder="__('p10.all_years')" />
        </div>
        <div>
            <label for="tl-from">{{ __('p10.filter_from') }}</label>
            <input type="date" id="tl-from" name="tl_from" value="{{ is_string($filters['from']) ? $filters['from'] : '' }}" min="2000-01-01" max="2100-12-31">
        </div>
        <div>
            <label for="tl-to">{{ __('p10.filter_to') }}</label>
            <input type="date" id="tl-to" name="tl_to" value="{{ is_string($filters['to']) ? $filters['to'] : '' }}" min="2000-01-01" max="2100-12-31">
        </div>
        <div class="p10-tl-btns">
            <button type="submit" class="btn btn-sm"><i class="fa-solid fa-filter" aria-hidden="true"></i>{{ __('p10.apply') }}</button>
            @if($filtered)
                <a class="btn btn-sm btn-ghost" href="{{ url()->current().($carry->isNotEmpty() ? '?'.http_build_query($carry->all()) : '') }}#timeline"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i>{{ __('kit.reset') }}</a>
            @endif
        </div>
    </form>

    @if($timeline->isEmpty())
        <x-ui.empty :text="$filtered ? __('p10.timeline_no_match') : __('p10.timeline_empty')" />
    @else
        <ol class="p10-tl">
            @foreach($timeline as $event)
                @php $key = $event['at']->format('Y-m'); @endphp
                @if($key !== $month)
                    @php $month = $key; @endphp
                    <li class="p10-tl-month" aria-hidden="true">{{ $event['at']->translatedFormat('F Y') }}</li>
                @endif
                <li class="p10-tl-item is-{{ $event['type'] }}">
                    <span class="p10-tl-dot"><i class="{{ $event['icon'] }}" aria-hidden="true"></i></span>
                    <div class="p10-tl-body">
                        <div class="p10-tl-title">
                            @if($event['link'])<a href="{{ $event['link'] }}">{{ $event['title'] }}</a>@else{{ $event['title'] }}@endif
                        </div>
                        @if($event['detail'])<div class="p10-tl-detail">{{ $event['detail'] }}</div>@endif
                        <div class="p10-tl-meta">
                            <span>{{ $event['at']->translatedFormat('d M Y') }}</span>
                            <span class="p10-tl-type">{{ $types[$event['type']] ?? $event['type'] }}</span>
                            @if($event['year_label'])<span>{{ $event['year_label'] }}</span>@endif
                        </div>
                    </div>
                </li>
            @endforeach
        </ol>

        @if($timeline->hasPages())
            <div class="ui-table-foot">
                <span>{{ __('kit.showing', ['from' => $timeline->firstItem() ?? 0, 'to' => $timeline->lastItem() ?? 0, 'total' => number_format($timeline->total())]) }}</span>
                {{ $timeline->onEachSide(1)->links() }}
            </div>
        @endif
        <p class="ui-cell-sub" style="margin:.8rem 0 0">{{ __('p10.timeline_cap_note', ['cap' => \Modules\AcademicCore\Services\StudentTimelineService::SOURCE_CAP]) }}</p>
    @endif
</div>
