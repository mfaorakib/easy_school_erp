@extends('guardianportal::layouts.portal')

@section('title', __('ui.payment_history'))

@section('content')
    @use('Modules\GuardianPortal\Support\PortalFormat', 'F')

    <x-gp::page-header :title="__('ui.payment_history')">
        @if($activeChild ?? null)
            <x-slot:actions>
                <x-gp::button variant="ghost" :href="route('portal.children.show', $activeChild->id).'#fees'" icon="wallet">{{ __('ui.gp_fee_summary_and_pay') }}</x-gp::button>
            </x-slot:actions>
        @endif
    </x-gp::page-header>

    @if ($payments->isEmpty())
        <x-gp::card>
            <x-gp::empty-state icon="receipt" :text="__('ui.gp_no_payments')"/>
        </x-gp::card>
    @else
        <x-gp::table>
            <x-slot:head>
                <th>{{ __('ui.receipts') }}</th>
                <th>{{ __('ui.student') }}</th>
                <th>{{ __('ui.gp_fee') }}</th>
                <th>{{ __('ui.amount') }}</th>
                <th>{{ __('ui.method') }}</th>
                <th>{{ __('ui.date') }}</th>
                <th><span class="sr-only">{{ __('ui.actions') }}</span></th>
            </x-slot:head>
            @foreach ($payments as $p)
                <tr>
                    <td data-primary class="num">{{ $p->receipt_no }}</td>
                    <td data-label="{{ __('ui.student') }}">{{ $p->assignment->student->full_name ?? '—' }}</td>
                    <td data-label="{{ __('ui.gp_fee') }}">{{ $p->assignment->master->type->name ?? '—' }}</td>
                    <td data-label="{{ __('ui.amount') }}" class="num strong">{{ F::money($p->amount) }}</td>
                    <td data-label="{{ __('ui.method') }}">{{ $p->method }}</td>
                    <td data-label="{{ __('ui.date') }}">{{ F::date($p->paid_on) }}</td>
                    <td class="cell-actions" data-label="">
                        <x-gp::button variant="ghost" size="sm" :href="route('portal.payments.receipt', $p)" icon="receipt">{{ __('ui.view') }}</x-gp::button>
                    </td>
                </tr>
            @endforeach
        </x-gp::table>
        <x-gp::pagination :paginator="$payments"/>
    @endif
@endsection
