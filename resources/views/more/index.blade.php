@extends('layouts.admin')
@section('title', __('mt.more_title'))

@section('content')
@include('more._style')
<x-ui.page-head :title="__('mt.more_title')" :subtitle="__('mt.more_sub')" />

{{-- Opens the same top-bar search (students, staff, pages): on a phone it is the fastest way to anything. --}}
<button type="button" class="more-search" data-gs-open>
    <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>{{ __('gs.placeholder') }}
</button>

{{-- Pinned pages as big rows (filled by the pins script; hidden when nothing is pinned). --}}
<div class="pin-rows" data-pin-strip="rows" hidden></div>

<div class="more-grid">
    @foreach($sections as $s)
        <a href="{{ route('more.section', $s['key']) }}" class="more-card">
            <span class="more-ic">
                @if(str_starts_with($s['icon'], 'fa-'))<i class="{{ $s['icon'] }}" aria-hidden="true"></i>@else<span aria-hidden="true">{{ $s['icon'] }}</span>@endif
            </span>
            <span class="more-t">{{ $s['label'] }}</span>
            <span class="more-n">{{ __('mt.pages_n', ['n' => $s['count']]) }}</span>
        </a>
    @endforeach
</div>
@endsection
