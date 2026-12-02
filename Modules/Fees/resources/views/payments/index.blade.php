@extends('layouts.admin')
@section('title', __('ui.receipts'))

@section('content')
<x-ui.page-head :title="__('ui.receipts')" :subtitle="__('a4.receipts_hint')">
    @can('fees.collect')
        <a href="{{ route('fees.collect.index') }}" class="btn"><i class="fa-solid fa-hand-holding-dollar" aria-hidden="true"></i>{{ __('ui.fee_collect') }}</a>
    @endcan
    {{-- Print everything the filters below match (voided receipts never print; capped). Hidden on the Trash tab. --}}
    @unless(request()->boolean('trashed'))
        <form method="GET" action="{{ route('fees.payments.receipts.print') }}" target="_blank" data-turbo="false" data-no-guard
              style="display:inline-flex;gap:.5rem;align-items:center;flex-wrap:wrap;margin:0" title="{{ __('p3.print_cap_hint', ['cap' => \Modules\Fees\Http\Controllers\FeeReceiptPrintController::CAP]) }}">
            <input type="hidden" name="scope" value="filtered">
            @foreach(\Modules\Fees\Support\PaymentListFilter::KEYS as $key)
                @if(request()->filled($key) && is_string(request($key)))<input type="hidden" name="{{ $key }}" value="{{ request($key) }}">@endif
            @endforeach
            <select name="layout" data-native aria-label="{{ __('p3.layout') }}" style="width:auto;min-width:10.5rem;margin:0">
                <option value="1">{{ __('p3.layout_1') }}</option>
                <option value="2">{{ __('p3.layout_2') }}</option>
            </select>
            <button type="submit" class="btn btn-ghost"><i class="fa-solid fa-print" aria-hidden="true"></i>{{ __('p3.print_all_matching', ['n' => number_format($payments->total())]) }}</button>
        </form>
    @endunless
</x-ui.page-head>

{{-- Money rows: no Delete-selected bar (a receipt is voided one at a time, with a reason). The bar here only prints. --}}
<x-ui.table :paginator="$payments" :search="__('a4.receipts_search_ph')" trash
            :selectable="! request()->boolean('trashed')" :bulk="route('fees.payments.receipts.print')" bulk-can="fees.view" :bulk-delete="false">
    {{-- Print the ticked receipts: opens the print page in a new tab (voided ones never print). --}}
    <x-slot:bulkActions>
        <select name="layout" data-native aria-label="{{ __('p3.layout') }}" style="width:auto;min-width:10.5rem;margin:0">
            <option value="1">{{ __('p3.layout_1') }}</option>
            <option value="2">{{ __('p3.layout_2') }}</option>
        </select>
        <button class="btn btn-sm" type="submit" formtarget="_blank" data-turbo="false">
            <i class="fa-solid fa-print" aria-hidden="true"></i>{{ __('p3.print_receipts') }}
        </button>
    </x-slot:bulkActions>
    <x-slot:filters>
        <x-form.select name="method" :options="$methods" :value="request('method')" :placeholder="__('a4.pay_method').': '.__('ui.all')" />
        <x-form.input type="date" name="from" :value="request('from')" :aria-label="__('ui.from')" />
        <x-form.input type="date" name="to" :value="request('to')" :aria-label="__('ui.to')" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.receipt') }}</th>
        <th>{{ __('ui.student') }}</th>
        <th>{{ __('ui.date') }}</th>
        <th class="col-num">{{ __('ui.amount') }}</th>
        <th>{{ __('a4.pay_method') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($payments as $p)
        <x-ui.tr :loop="$loop" :row="$p">
            <td><div class="ui-cell-title">{{ $p->receipt_no }}</div><div class="ui-cell-sub">{{ $p->assignment?->master?->type?->name ?? '—' }}</div></td>
            <td><div class="ui-cell-title">{{ $p->assignment?->student?->full_name ?? '—' }}</div><div class="ui-cell-sub">{{ $p->assignment?->student?->admission_no }}</div></td>
            <td>{{ $p->paid_on?->format('d M Y') }}</td>
            <td class="col-num">{{ number_format((float) $p->amount + (float) $p->fine, 2) }}@if((float) $p->fine > 0)<div class="ui-cell-sub">{{ __('a4.incl_fine', ['amount' => number_format((float) $p->fine, 2)]) }}</div>@endif</td>
            <td>{{ $p->method }}@if($p->reference)<div class="ui-cell-sub">{{ $p->reference }}</div>@endif</td>
            <td>
                @if($p->trashed())
                    <x-ui.badge tone="danger" :label="__('a4.voided')" />
                    @if($p->void_reason)<div class="ui-cell-sub">{{ $p->void_reason }}</div>@endif
                @elseif($p->isFullyRefunded())
                    <x-ui.badge tone="muted" :label="__('a4.refunded')" />
                @elseif((float) $p->refunded_amount > 0)
                    <x-ui.badge tone="warning" :label="__('a4.part_refunded', ['amount' => number_format((float) $p->refunded_amount, 2)])" />
                @else
                    <x-ui.badge status="paid" :label="__('a4.st_paid')" />
                @endif
            </td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('fees.payments.receipt', $p)" view-can="fees.view"
                    :delete="route('fees.payments.destroy', $p)" delete-can="fees.void"
                    :restore="route('fees.payments.restore', $p->id)"
                    :force="route('fees.payments.force', $p->id)"
                    :trashed="$p->trashed()" :name="$p->receipt_no" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
