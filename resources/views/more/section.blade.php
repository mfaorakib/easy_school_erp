@extends('layouts.admin')
@section('title', $section['label'])

@section('content')
@include('more._style')
<x-ui.page-head :title="$section['label']" :back="route('more.index')" />

@foreach($groups as $g)
    @php
        // Daily work first; the set-once links sit in a collapsed "Setup" block (see SidebarNav::SETUP_LINKS).
        $from = $g['setup_from'] ?? null;
        $daily = $from === null ? $g['links'] : array_slice($g['links'], 0, $from);
        $setup = $from === null ? [] : array_slice($g['links'], $from);
        $setupActive = collect($setup)->contains(fn ($l) => ! empty($l[3]));
    @endphp
    <div class="card more-group">
        <h2 class="more-gt">
            @if(! empty($g['icon']))<i class="{{ $g['icon'] }}" aria-hidden="true"></i>@endif{{ $g['label'] }}
        </h2>
        @foreach($daily as $l)
            <a href="{{ $l[2] }}" class="more-link {{ ! empty($l[3]) ? 'is-active' : '' }}">
                <span>{{ $l[1] }}</span><i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
            </a>
        @endforeach

        @if($setup)
            <details class="more-setup" @if($setupActive) open @endif>
                <summary>
                    <i class="fa-solid fa-gear" aria-hidden="true"></i><span>{{ __('nv.setup_title') }}</span>
                    <span class="more-setup-n">{{ count($setup) }}</span>
                    <i class="fa-solid fa-chevron-down more-setup-caret" aria-hidden="true"></i>
                </summary>
                @foreach($setup as $l)
                    <a href="{{ $l[2] }}" class="more-link {{ ! empty($l[3]) ? 'is-active' : '' }}">
                        <span>{{ $l[1] }}</span><i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
                    </a>
                @endforeach
            </details>
        @endif
    </div>
@endforeach
@endsection
