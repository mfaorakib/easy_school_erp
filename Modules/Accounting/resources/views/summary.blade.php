@extends('layouts.admin')
@section('title', __('ui.summary'))

@section('content')
<x-ui.page-head :title="__('ui.summary')" />

{{-- Session picker — filters by academic_year_id, not by date, so money that
     belongs to a session still counts as that session's even when it is
     collected outside its calendar span. Leaving the dates blank shows the
     whole session; filling them narrows within it. --}}
<x-form method="GET" :action="route('accounting.summary')" :submit="__('ui.generate')">
    <x-form.select name="academic_year_id" :label="__('ui.academic_year')" col="4" :value="$yearId ?? 'all'"
                   :options="['all' => __('ui.all')] + $years->mapWithKeys(fn ($y) => [$y->id => $y->title.($y->is_active ? ' — '.__('ui.active') : '')])->all()"
                   :blank="false" />
    <x-form.input name="from" type="date" :label="__('ui.from')" :value="$from" col="4" />
    <x-form.input name="to" type="date" :label="__('ui.to')" :value="$to" col="4" />
    <p class="es-hint" style="grid-column:1/-1;margin:0">
        @if($year)
            {!! __('a3.summary_showing_year', ['year' => '<strong>'.e($year->title).'</strong>', 'scope' => $from && $to ? __('a3.narrowed_to_dates') : __('a3.whole_session')]) !!}
        @else
            {!! __('a3.summary_showing_all', ['scope' => $from && $to ? ', '.__('a3.narrowed_to_dates') : '']) !!}
        @endif
        {{ __('a3.summary_year_note') }}
    </p>
</x-form>

<x-ui.detail :items="[
    __('ui.total_income') => number_format($data['income'], 2),
    __('ui.total_expense') => number_format($data['expense'], 2),
    __('ui.net_balance') => number_format($data['net'], 2),
]" />

<x-ui.table :paginator="$incomeRows" :title="__('ui.income').' — '.__('ui.head')">
    <x-slot:head>
        <th>{{ __('ui.head') }}</th>
        <th class="col-num">{{ __('ui.amount') }}</th>
    </x-slot:head>
    @foreach($incomeRows as $headName => $amount)
        <x-ui.tr :loop="$loop">
            <td>{{ $headName }}</td>
            <td class="col-num">{{ number_format($amount, 2) }}</td>
        </x-ui.tr>
    @endforeach
</x-ui.table>

<x-ui.table :paginator="$expenseRows" :title="__('ui.expense').' — '.__('ui.head')" :per-page="false">
    <x-slot:head>
        <th>{{ __('ui.head') }}</th>
        <th class="col-num">{{ __('ui.amount') }}</th>
    </x-slot:head>
    @foreach($expenseRows as $headName => $amount)
        <x-ui.tr :loop="$loop">
            <td>{{ $headName }}</td>
            <td class="col-num">{{ number_format($amount, 2) }}</td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
