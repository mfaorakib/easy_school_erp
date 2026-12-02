@extends('guardianportal::layouts.portal')

@section('title', __('ui.notices'))

@section('content')
    @use('Modules\GuardianPortal\Support\PortalFormat', 'F')

    <x-gp::page-header :title="__('ui.notices')"/>

    <x-gp::card>
        @if($notices->isEmpty())
            <x-gp::empty-state icon="bullhorn" :text="__('ui.no_notices_yet')"/>
        @else
            <div class="list">
                @foreach($notices as $notice)
                    <article class="list-item" style="flex-direction:column;gap:.35rem">
                        <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:.75rem;width:100%">
                            <h2 class="list-title" style="font-size:1.02rem">{{ $notice->title }}</h2>
                            <span class="list-date">{{ F::date($notice->notice_date, 'd M Y') }}</span>
                        </div>
                        @if($notice->description)
                            <p class="list-sub" style="margin:0;font-size:.92rem;white-space:pre-line">{{ $notice->description }}</p>
                        @endif
                    </article>
                @endforeach
            </div>
        @endif
    </x-gp::card>
    <x-gp::pagination :paginator="$notices"/>

    <x-gp::card :title="__('ui.events')">
        @if($events->isEmpty())
            <x-gp::empty-state icon="calendar-days" :text="__('ui.no_upcoming_events')"/>
        @else
            <div class="list">
                @foreach($events as $event)
                    <div class="list-item" style="align-items:center">
                        <div style="display:flex;align-items:center;gap:.8rem;min-width:0">
                            <span class="stat-icon" aria-hidden="true" style="width:40px;height:40px"><i class="fa-solid fa-calendar-days"></i></span>
                            <div class="list-title">{{ $event->title }}</div>
                        </div>
                        <x-gp::badge tone="info">{{ F::date($event->start_date, 'd M Y') }}</x-gp::badge>
                    </div>
                @endforeach
            </div>
        @endif
    </x-gp::card>
@endsection
