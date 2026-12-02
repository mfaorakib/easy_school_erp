@extends('layouts.admin')
@section('title', __('fr.rem_title'))

@section('content')
<x-ui.page-head :title="__('fr.rem_title')" :subtitle="__('fr.rem_sub')" :back="route('fees.collect.index')" />

<div class="card" style="margin-bottom:1rem">
    <p class="es-hint" style="margin:0"><i class="fa-solid fa-circle-info" aria-hidden="true"></i> {{ __('fr.rem_push_note') }}</p>
</div>

<x-form :action="route('fees.reminders.update')" method="PUT" :cancel="route('fees.collect.index')" width="wide">
    <x-form.checkbox name="enabled" :label="__('fr.rem_enabled')" :hint="__('fr.rem_enabled_hint')" :checked="$enabled" />
    <x-form.input name="before_days" type="number" min="0" max="60" step="1" :label="__('fr.rem_before')" :hint="__('fr.rem_before_hint')" :value="$beforeDays" required col="4" />
    <x-form.input name="repeat_days" type="number" min="1" max="90" step="1" :label="__('fr.rem_repeat')" :hint="__('fr.rem_repeat_hint')" :value="$repeatDays" required col="4" />
    <x-form.input name="min_amount" type="number" min="0.01" max="9999999" step="0.01" prefix="৳" :label="__('fr.rem_min')" :hint="__('fr.rem_min_hint')" :value="$minAmount" required col="4" />
</x-form>

<div class="stat-grid" style="margin:1rem 0">
    <div class="stat"><div class="n">{{ $stats['owing'] }}</div><div class="l">{{ __('fr.stat_owing') }}</div></div>
    <div class="stat"><div class="n">{{ $stats['overdue'] }}</div><div class="l">{{ __('fr.stat_overdue') }}</div></div>
    <div class="stat"><div class="n">{{ $stats['will_send'] }}</div><div class="l">{{ __('fr.stat_will') }}</div></div>
    <div class="stat"><div class="n">{{ $stats['no_account'] }}</div><div class="l">{{ __('fr.stat_no_account') }}</div></div>
</div>

<x-ui.table :paginator="$rows" :title="__('fr.rem_candidates')" :empty="__('fr.rem_nothing')">
    @if($stats['will_send'] > 0)
        <x-slot:toolbar>
            <form method="POST" action="{{ route('fees.reminders.send') }}"
                  data-confirm="{{ __('fr.confirm_send_now', ['n' => $stats['will_send']]) }}" data-confirm-tone="neutral" data-confirm-ok="{{ __('fr.send_now') }}">
                @csrf
                <button class="btn"><i class="fa-solid fa-bell" aria-hidden="true"></i> {{ __('fr.send_now') }}</button>
            </form>
        </x-slot:toolbar>
    @endif

    <x-slot:head>
        <th>{{ __('ui.student') }}</th>
        <th class="col-num">{{ __('fr.owes') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th>{{ __('fr.col_last') }}</th>
        <th>{{ __('fr.col_will') }}</th>
    </x-slot:head>

    @foreach($rows as $c)
        <x-ui.tr :loop="$loop">
            <td>
                <div class="ui-cell-title">{{ $c['student']->full_name }}</div>
                <div class="ui-cell-sub">#{{ $c['student']->admission_no }} · {{ __('fr.fees_n', ['n' => $c['count']]) }}</div>
            </td>
            <td class="col-num">৳ {{ number_format($c['due'], 2) }}</td>
            <td>
                @if($c['overdue'])
                    <x-ui.badge tone="danger">{{ __('fr.st_overdue', ['date' => $c['earliest']->format('d M')]) }}</x-ui.badge>
                @elseif($c['earliest'])
                    <x-ui.badge tone="warning">{{ __('fr.st_soon', ['date' => $c['earliest']->format('d M')]) }}</x-ui.badge>
                @else
                    <x-ui.badge tone="muted">{{ __('fr.st_undated') }}</x-ui.badge>
                @endif
            </td>
            <td>{{ $c['last'] ? $c['last']->format('d M Y') : '—' }}</td>
            <td>
                @if($c['users']->isEmpty())
                    <x-ui.badge tone="muted">{{ __('fr.will_none') }}</x-ui.badge>
                @elseif($c['cooling'])
                    <x-ui.badge tone="info">{{ __('fr.will_recent') }}</x-ui.badge>
                @else
                    <x-ui.badge tone="success">{{ __('fr.will_send') }}</x-ui.badge>
                @endif
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
