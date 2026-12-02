@extends('guardianportal::layouts.portal')

@section('title', $student->full_name)

@section('content')
    @use('Modules\GuardianPortal\Support\PortalFormat', 'F')
    @php
        $totalDue = collect($ledger)->sum(fn ($row) => $row['balance']['due']);
    @endphp

    <a href="{{ route('portal.dashboard') }}" class="back-link"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i>{{ __('ui.gp_home') }}</a>

    <x-gp::hero :student="$student" :due="$totalDue" tag="h1" style="margin-top:.4rem">
        @if($totalDue > 0)
            <x-gp::button variant="light" href="#fees" icon="wallet">{{ __('ui.pay_now') }}</x-gp::button>
        @endif
    </x-gp::hero>

    <div class="section-title" style="margin-top:0"><span>{{ __('ui.gp_quick_links') }}</span></div>
    <div class="grid-tiles" style="margin-bottom:1.2rem">
        <x-gp::tile icon="chart-line" tone="success" :href="route('portal.children.results', $student->id)" :label="__('ui.results')"/>
        <x-gp::tile icon="calendar-check" :href="route('portal.children.attendance', $student->id)" :label="__('ui.attendance_history')"/>
        <x-gp::tile icon="book-open" tone="info" :href="route('portal.children.homework', $student->id)" :label="__('ui.homework')"/>
        <x-gp::tile icon="lightbulb" tone="warning" :href="route('portal.children.lessons', $student->id)" :label="__('ui.lessons')"/>
        <x-gp::tile icon="table-cells" tone="info" :href="route('portal.children.routine', $student->id)" :label="__('ui.class_routine')"/>
        <x-gp::tile icon="file-pen" tone="warning" :href="route('portal.children.exams', $student->id)" :label="__('ui.exam_routine')"/>
        <x-gp::tile icon="envelope-open-text" :href="route('portal.children.leave.index', $student->id)" :label="__('ui.request_leave')"/>
        <x-gp::tile icon="folder-open" tone="success" :href="route('portal.children.documents', $student->id)" :label="__('ui.student_documents')"/>
    </div>

    <div id="fees" class="section-title"><span>{{ __('ui.fee_summary') }}</span></div>

    @if(empty($ledger))
        <x-gp::card>
            <x-gp::empty-state icon="wallet" :text="__('ui.gp_no_fees')"/>
        </x-gp::card>
    @else
        <x-gp::table>
            <x-slot:head>
                <th>{{ __('ui.name') }}</th>
                <th>{{ __('ui.amount') }}</th>
                <th>{{ __('ui.discount') }}</th>
                <th>{{ __('ui.paid') }}</th>
                <th>{{ __('ui.due') }}</th>
                <th>{{ __('ui.status') }}</th>
                <th>{{ __('ui.actions') }}</th>
            </x-slot:head>
            @foreach($ledger as $row)
                @php $balance = $row['balance']; @endphp
                <tr>
                    <td data-primary class="strong">{{ $row['assignment']->master->type->name ?? '—' }}</td>
                    <td data-label="{{ __('ui.amount') }}" class="num">{{ F::money($balance['amount']) }}</td>
                    <td data-label="{{ __('ui.discount') }}" class="num">{{ F::money($balance['discount']) }}</td>
                    <td data-label="{{ __('ui.paid') }}" class="num">{{ F::money($balance['paid']) }}</td>
                    <td data-label="{{ __('ui.due') }}" class="num strong">{{ F::money($balance['due']) }}</td>
                    <td data-label="{{ __('ui.status') }}"><x-gp::badge :tone="F::feeTone($balance['status'])" :dot="true">{{ F::feeLabel($balance['status']) }}</x-gp::badge></td>
                    <td class="cell-actions" data-label="">
                        @if($balance['due'] > 0)
                            @if($paymentMethods->isNotEmpty())
                                <form method="POST" action="{{ route('portal.pay.start') }}">
                                    @csrf
                                    <input type="hidden" name="fee_assignment_id" value="{{ $row['assignment']->id }}">
                                    <input type="hidden" name="amount" value="{{ $balance['due'] }}">
                                    <select name="payment_method_id" aria-label="{{ __('ui.payment_method') }}">
                                        @foreach($paymentMethods as $method)
                                            <option value="{{ $method->id }}">{{ $method->name }}</option>
                                        @endforeach
                                    </select>
                                    <button type="submit" class="btn">{{ __('ui.pay_now') }}</button>
                                </form>
                            @endif
                        @else
                            <x-gp::badge tone="success">&#10003;</x-gp::badge>
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-gp::table>
    @endif
@endsection
