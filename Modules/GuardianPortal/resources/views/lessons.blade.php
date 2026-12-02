@extends('guardianportal::layouts.portal')

@section('title', __('ui.lessons'))

@section('content')
    @use('Modules\GuardianPortal\Support\PortalFormat', 'F')

    <x-gp::page-header :title="__('ui.lessons')" :subtitle="$student->full_name"
                       :back="route('portal.children.show', $student->id)" :back-label="$student->full_name"/>

    @if($lessons->isEmpty())
        <x-gp::card>
            <x-gp::empty-state icon="lightbulb" :text="__('ui.no_records')"/>
        </x-gp::card>
    @else
        @foreach($lessons as $lesson)
            @php
                $done = $lesson->topics->where('is_complete', true)->count();
                $total = $lesson->topics->count();
                $percent = $total > 0 ? (int) round($done / $total * 100) : 0;
            @endphp
            <x-gp::card>
                <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:.75rem;flex-wrap:wrap">
                    <div style="min-width:0">
                        <h2 class="list-title" style="font-size:1.05rem">{{ $lesson->title }}</h2>
                        <div class="list-sub">
                            {{ $lesson->subject?->name ?? '—' }}
                            @if($lesson->teacher) · {{ $lesson->teacher->displayName() }} @endif
                            @if($lesson->lesson_date) · {{ F::date($lesson->lesson_date) }} @endif
                        </div>
                    </div>
                    @if($total > 0)
                        <x-gp::badge :tone="$percent >= 100 ? 'success' : 'info'" :dot="true">{{ __('ui.progress') }}: {{ $percent }}%</x-gp::badge>
                    @endif
                </div>

                @if($total > 0)
                    <div class="meter" style="margin-top:.8rem" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $percent }}" aria-label="{{ __('ui.progress') }}"><i style="width:{{ $percent }}%"></i></div>
                @endif

                @if($lesson->description)
                    <p style="margin:.8rem 0 0">{{ $lesson->description }}</p>
                @endif

                @if($total > 0)
                    <ul class="list" style="list-style:none;margin:.8rem 0 0;padding:0;gap:.1rem">
                        @foreach($lesson->topics as $topic)
                            <li style="display:flex;align-items:flex-start;gap:.6rem;padding:.35rem 0;{{ $topic->is_complete ? 'color:var(--muted)' : '' }}">
                                <i class="fa-solid {{ $topic->is_complete ? 'fa-circle-check' : 'fa-circle' }}" aria-hidden="true"
                                   style="margin-top:.28rem;font-size:.9rem;color:{{ $topic->is_complete ? 'var(--success)' : 'var(--border-strong)' }}"></i>
                                <span style="{{ $topic->is_complete ? 'text-decoration:line-through' : '' }}">{{ $topic->title }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-gp::card>
        @endforeach
        <x-gp::pagination :paginator="$lessons"/>
    @endif
@endsection
