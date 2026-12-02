@extends('guardianportal::layouts.portal')

@section('title', __('ui.dashboard'))

@section('content')
    @use('Modules\GuardianPortal\Support\PortalFormat', 'F')

    <div class="greeting">
        <small>{{ __('ui.welcome') }}</small>
        <h1>{{ auth()->user()->name }}</h1>
    </div>

    @include('partials.push-prompt')

    @if($children->isEmpty() || ! $activeChild)
        <x-gp::card>
            <x-gp::empty-state icon="user-graduate" :title="__('ui.my_children')" :text="__('ui.gp_no_children')"/>
        </x-gp::card>
    @else
        @php
            $child = $activeChild;
            $due = $summaries[$child->id]['due'] ?? 0;
            $base = route('portal.children.show', $child->id);
            $att = $overview['attendance'];
            $result = $overview['result'];
            $nextExam = $overview['next_exam'];
            $attTone = $att['total'] === 0 ? 'primary' : ($att['percent'] >= 90 ? 'success' : ($att['percent'] >= 75 ? 'warning' : 'danger'));
        @endphp

        {{-- Child switcher: one chip per child, only when there is a choice. --}}
        @if($children->count() > 1)
            <nav class="chips" aria-label="{{ __('ui.gp_switch_child') }}">
                @foreach($children as $c)
                    <a href="{{ route('portal.dashboard', ['child' => $c->id]) }}" class="chip" aria-current="{{ $c->id === $child->id ? 'true' : 'false' }}">
                        <x-gp::avatar :name="$c->full_name" :photo="$c->photo" size="sm"/>{{ $c->full_name }}
                    </a>
                @endforeach
            </nav>
        @endif

        <x-gp::hero :student="$child" :due="$due">
            @if($due > 0)
                <x-gp::button variant="light" :href="$base.'#fees'" icon="wallet">{{ __('ui.pay_now') }}</x-gp::button>
            @endif
            <x-gp::button variant="onhero" :href="$base">{{ __('ui.gp_view_details') }}</x-gp::button>
        </x-gp::hero>

        <div class="grid-stats">
            @if($att['total'] > 0)
                <x-gp::stat icon="calendar-check" :tone="$attTone" :label="__('ui.attendance_rate')"
                            :value="rtrim(rtrim(number_format($att['percent'], 1), '0'), '.').'%'"
                            :meter="$att['percent']"
                            :hint="__('ui.gp_present_days', ['present' => $att['present'], 'total' => $att['total']])"
                            :href="route('portal.children.attendance', $child->id)"/>
            @else
                <x-gp::stat icon="calendar-check" :label="__('ui.attendance_rate')" value="—" :hint="__('ui.gp_no_attendance')"
                            :href="route('portal.children.attendance', $child->id)"/>
            @endif

            <x-gp::stat icon="wallet" :tone="$due > 0 ? 'danger' : 'success'" :label="__('ui.gp_fees_due')"
                        :value="$due > 0 ? F::money($due) : '✓'"
                        :hint="$due > 0 ? __('ui.pay_now') : __('ui.gp_all_paid')"
                        :href="$base.'#fees'"/>

            @if($result)
                <x-gp::stat icon="chart-line" :tone="$result->is_pass ? 'success' : 'danger'" :label="__('ui.gp_latest_result')"
                            :value="'GPA '.number_format($result->gpa, 2)"
                            :hint="collect([$result->exam?->name, $result->grade])->filter()->implode(' · ')"
                            :href="route('portal.children.results', $child->id)">
                    <div><x-gp::badge :tone="$result->is_pass ? 'success' : 'danger'" :dot="true">{{ $result->is_pass ? __('ui.pass') : __('ui.fail') }}</x-gp::badge></div>
                </x-gp::stat>
            @else
                <x-gp::stat icon="chart-line" :label="__('ui.gp_latest_result')" value="—" :hint="__('ui.gp_no_result_yet')"
                            :href="route('portal.children.results', $child->id)"/>
            @endif

            @if($nextExam)
                <x-gp::stat icon="file-pen" tone="info" :label="__('ui.gp_next_exam')" :small="true"
                            :value="$nextExam->subject?->name ?? $nextExam->exam?->name"
                            :hint="F::date($nextExam->exam_date, 'D, d M').($nextExam->exam?->name ? ' · '.$nextExam->exam->name : '')"
                            :href="route('portal.children.exams', $child->id)"/>
            @else
                <x-gp::stat icon="file-pen" tone="info" :label="__('ui.gp_next_exam')" value="—" :hint="__('ui.gp_no_upcoming_exam')"
                            :href="route('portal.children.exams', $child->id)"/>
            @endif
        </div>

        <div class="section-title"><span>{{ __('ui.gp_quick_links') }}</span></div>
        <div class="grid-tiles">
            <x-gp::tile icon="chart-line" tone="success" :href="route('portal.children.results', $child->id)" :label="__('ui.results')"/>
            <x-gp::tile icon="calendar-check" :href="route('portal.children.attendance', $child->id)" :label="__('ui.attendance')"/>
            <x-gp::tile icon="book-open" tone="info" :href="route('portal.children.homework', $child->id)" :label="__('ui.homework')"/>
            <x-gp::tile icon="lightbulb" tone="warning" :href="route('portal.children.lessons', $child->id)" :label="__('ui.lessons')"/>
            <x-gp::tile icon="table-cells" tone="info" :href="route('portal.children.routine', $child->id)" :label="__('ui.class_routine')"/>
            <x-gp::tile icon="file-pen" tone="warning" :href="route('portal.children.exams', $child->id)" :label="__('ui.exam_routine')"/>
            <x-gp::tile icon="envelope-open-text" :href="route('portal.children.leave.index', $child->id)" :label="__('ui.leave')"/>
            <x-gp::tile icon="folder-open" tone="success" :href="route('portal.children.documents', $child->id)" :label="__('ui.student_documents')"/>
        </div>

        <div class="section-title">
            <span>{{ __('ui.gp_latest_notices') }}</span>
            <a href="{{ route('portal.notices.index') }}">{{ __('ui.view_all') }}</a>
        </div>
        <x-gp::card>
            @if($latestNotices->isEmpty())
                <x-gp::empty-state icon="bullhorn" :text="__('ui.no_notices_yet')"/>
            @else
                <div class="list">
                    @foreach($latestNotices as $notice)
                        <div class="list-item">
                            <div style="min-width:0">
                                <div class="list-title">{{ $notice->title }}</div>
                                @if($notice->description)<div class="list-sub">{{ \Illuminate\Support\Str::limit(strip_tags($notice->description), 110) }}</div>@endif
                            </div>
                            <div class="list-date">{{ F::date($notice->notice_date, 'd M') }}</div>
                        </div>
                    @endforeach
                </div>
            @endif
        </x-gp::card>
    @endif
@endsection
