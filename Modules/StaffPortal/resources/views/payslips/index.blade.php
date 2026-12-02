@extends('staffportal::layouts.portal')

@section('title', __('ui.my_payslips'))

@section('content')
    <x-gp::page-header :title="__('ui.my_payslips')" :back="route('staffportal.dashboard')" :back-label="__('ui.gp_home')"/>

    @php($hasAdvances = $payslips->contains(fn ($p) => (float) $p->advance_deduction > 0))

    @if($payslips->isEmpty())
        <x-gp::card>
            <x-gp::empty-state icon="money-check-dollar" :text="__('ui.no_records')"/>
        </x-gp::card>
    @else
        <x-gp::table>
            <x-slot:head>
                <th>#</th>
                <th>{{ __('ui.period') }}</th>
                <th>{{ __('ui.gross') }} {{ __('ui.earnings') }}</th>
                <th>{{ __('ui.deductions') }}</th>
                @if($hasAdvances)<th>{{ __('ui.advance_deduction') }}</th>@endif
                <th>{{ __('ui.net_pay') }}</th>
                <th>{{ __('ui.status') }}</th>
                <th>{{ __('ui.actions') }}</th>
            </x-slot:head>
            @foreach($payslips as $payslip)
                <tr>
                    <td data-label="#" class="num">{{ $payslips->firstItem() + $loop->index }}</td>
                    <td data-primary>{{ $payslip->period }}</td>
                    <td data-label="{{ __('ui.gross') }} {{ __('ui.earnings') }}" class="num">{{ number_format((float) $payslip->gross_earnings, 2) }}</td>
                    <td data-label="{{ __('ui.deductions') }}" class="num">{{ number_format((float) $payslip->total_deductions, 2) }}</td>
                    @if($hasAdvances)
                        <td data-label="{{ __('ui.advance_deduction') }}" class="num">{{ (float) $payslip->advance_deduction > 0 ? number_format((float) $payslip->advance_deduction, 2) : '—' }}</td>
                    @endif
                    <td data-label="{{ __('ui.net_pay') }}" class="num strong">
                        {{ number_format((float) $payslip->net_pay, 2) }}
                        @if((float) $payslip->advance_deduction > 0)
                            <div class="muted" style="font-size:.8rem">{{ __('ui.payable_amount') }}: {{ number_format($payslip->payableAmount(), 2) }}</div>
                        @endif
                    </td>
                    <td data-label="{{ __('ui.status') }}">
                        <x-gp::badge :tone="$payslip->isPaid() ? 'success' : 'warning'" :dot="true">{{ $payslip->isPaid() ? __('ui.paid') : __('ui.generated') }}</x-gp::badge>
                    </td>
                    <td class="cell-actions">
                        <x-gp::button :href="route('staffportal.payslips.show', $payslip)" variant="ghost" size="sm" icon="eye">{{ __('ui.view') }}</x-gp::button>
                    </td>
                </tr>
            @endforeach
        </x-gp::table>
        <x-gp::pagination :paginator="$payslips"/>
    @endif
@endsection
