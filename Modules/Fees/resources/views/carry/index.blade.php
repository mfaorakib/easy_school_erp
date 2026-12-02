@extends('layouts.admin')
@section('title', __('fr.carry_title'))

@section('content')
<x-ui.page-head :title="__('fr.carry_title')" :subtitle="__('fr.carry_sub')" :back="route('fees.collect.index')" />

@if($rows === null)
    <div class="card">
        <p class="es-hint">{{ __('fr.pick_two_years') }}</p>
    </div>
@endif

<x-ui.table :paginator="$rows ?? new \Illuminate\Pagination\LengthAwarePaginator([], 0, 20)" :title="__('fr.owing_students')" :empty="__('fr.nothing_to_carry')">
    <x-slot:filters>
        <x-form.select name="from_year_id" :options="$years" :value="$fromId" :placeholder="__('fr.from_year')" />
        <x-form.select name="to_year_id" :options="$years" :value="$toId" :placeholder="__('fr.to_year')" />
    </x-slot:filters>

    @if($rows !== null && $summary['students'] > 0)
        <x-slot:toolbar>
            <form method="POST" action="{{ route('fees.carry.store') }}"
                  data-confirm="{{ __('fr.confirm_carry', ['n' => $summary['students'], 'amount' => number_format($summary['total'], 2), 'year' => $toYearTitle]) }}"
                  data-confirm-tone="neutral" data-confirm-ok="{{ __('fr.carry_now') }}">
                @csrf
                <input type="hidden" name="from_year_id" value="{{ $fromId }}">
                <input type="hidden" name="to_year_id" value="{{ $toId }}">
                <button class="btn"><i class="fa-solid fa-forward" aria-hidden="true"></i> {{ __('fr.carry_now') }}</button>
            </form>
        </x-slot:toolbar>
    @endif

    <x-slot:head>
        <th>{{ __('ui.student') }}</th>
        <th class="col-num">{{ __('fr.owes') }}</th>
        <th>{{ __('ui.status') }}</th>
    </x-slot:head>

    @foreach($rows ?? [] as $r)
        <x-ui.tr :loop="$loop">
            <td>
                <div class="ui-cell-title">{{ $r['student']->full_name }}</div>
                <div class="ui-cell-sub">#{{ $r['student']->admission_no }}@unless($r['student']->is_active) · {{ __('gs.inactive') }}@endunless</div>
            </td>
            <td class="col-num">৳ {{ number_format($r['due'], 2) }}</td>
            <td>
                @if($r['state'] === 'new')
                    <x-ui.badge tone="warning">{{ __('fr.state_new') }}</x-ui.badge>
                @elseif($r['state'] === 'carried')
                    <x-ui.badge tone="info">{{ __('fr.state_carried') }}</x-ui.badge>
                @else
                    <x-ui.badge tone="success">{{ __('fr.state_collecting') }}</x-ui.badge>
                @endif
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>

@if($rows !== null && $summary['students'] > 0)
    <div class="stat-grid" style="margin-top:1rem">
        <div class="stat"><div class="n">{{ $summary['students'] }}</div><div class="l">{{ __('fr.sum_students') }}</div></div>
        <div class="stat"><div class="n">৳ {{ number_format($summary['total'], 0) }}</div><div class="l">{{ __('fr.sum_total') }}</div></div>
        <div class="stat"><div class="n">{{ $summary['carried'] }}</div><div class="l">{{ __('fr.sum_carried') }}</div></div>
    </div>
    <p class="es-hint" style="margin-top:.8rem">{{ __('fr.carry_note') }}</p>
@endif
@endsection
