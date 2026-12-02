@extends('layouts.admin')
@section('title', __('ui.fees_collection_report'))

@section('content')
<x-ui.page-head :title="__('ui.fees_collection_report')" :subtitle="$from.' → '.$to">
    @include('reports::partials.export', ['route' => 'reports.fees.collection.export', 'params' => ['from' => $from, 'to' => $to, 'class_id' => $classId, 'method' => request('method')]])
</x-ui.page-head>

<x-ui.detail :items="[
    __('ui.collected') => number_format($data['total_amount'], 2),
    __('a4.fine') => number_format($data['total_fine'], 2),
    __('a4.discount') => number_format($data['total_discount'], 2),
]" />

<x-ui.table :paginator="$payments">
    <x-slot:filters>
        <x-form.input type="date" name="from" :value="$from" :aria-label="__('ui.from_date')" />
        <x-form.input type="date" name="to" :value="$to" :aria-label="__('ui.to_date')" />
        <x-form.select name="class_id" :options="$classes" :value="$classId" :placeholder="__('ui.classes').': '.__('ui.all')" />
        <x-form.select name="method" :options="$methods" :value="request('method')" :placeholder="__('a4.pay_method').': '.__('ui.all')" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.date') }}</th>
        <th>{{ __('ui.student') }}</th>
        <th>{{ __('a4.fee_type') }}</th>
        <th class="col-num">{{ __('ui.amount') }}</th>
        <th class="col-num">{{ __('a4.fine') }}</th>
        <th class="col-num">{{ __('a4.discount') }}</th>
        <th>{{ __('a4.pay_method') }}</th>
        <th>{{ __('a4.received_by') }}</th>
    </x-slot:head>
    @foreach($payments as $p)
        <x-ui.tr :loop="$loop">
            <td>{{ $p->paid_on?->format('d M Y') }}</td>
            <td><div class="ui-cell-title">{{ optional(optional($p->assignment)->student)->full_name ?? '—' }}</div></td>
            <td>{{ optional(optional(optional($p->assignment)->master)->type)->name ?? '—' }}</td>
            <td class="col-num">{{ number_format($p->amount, 2) }}</td>
            <td class="col-num">{{ number_format($p->fine, 2) }}</td>
            <td class="col-num">{{ number_format($p->discount, 2) }}</td>
            <td>{{ $p->method }}</td>
            <td>{{ optional($p->receiver)->name ?? '—' }}</td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
