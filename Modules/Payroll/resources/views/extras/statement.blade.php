@extends('payroll::extras.print')

@section('sheet')
    @php $t = $summary['totals']; @endphp
    <div class="sub"><strong>{{ __('p8.statement') }}</strong>
        @if($from || $to) — {{ $from ? \Illuminate\Support\Carbon::parse($from)->format('d M Y') : '…' }} → {{ $to ? \Illuminate\Support\Carbon::parse($to)->format('d M Y') : '…' }}@endif
    </div>

    <table class="grid">
        <tr><th style="width:22%">{{ __('ui.staff') }}</th><td>{{ $member->full_name }}</td><th style="width:20%">{{ __('p8.staff_no') }}</th><td>{{ $member->staff_no ?: '—' }}</td></tr>
        <tr><th>{{ __('p8.designation') }}</th><td colspan="3">{{ $member->designation?->title ?: '—' }}</td></tr>
    </table>

    @if($rows->isEmpty())
        <div class="empty">{{ __('p8.statement_empty') }}</div>
    @else
        <table class="grid">
            <thead><tr>
                <th>{{ __('p8.kind') }}</th>
                <th class="num">{{ __('p8.entries') }}</th>
                <th class="num">{{ __('ui.total') }}</th>
                <th class="num">{{ __('p8.status_pending') }}</th>
                <th class="num">{{ __('p8.status_in_payslip') }}</th>
                <th class="num">{{ __('p8.status_paid') }}</th>
            </tr></thead>
            <tbody>
                @foreach($summary['by_kind'] as $kind => $k)
                    <tr>
                        <td>{{ __('p8.kind_'.$kind) }}</td>
                        <td class="num">{{ $k['count'] }}</td>
                        <td class="num">{{ number_format($k['total'], 2) }}</td>
                        <td class="num">{{ number_format($k['pending'], 2) }}</td>
                        <td class="num">{{ number_format($k['in_payslip'], 2) }}</td>
                        <td class="num">{{ number_format($k['paid'], 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot><tr>
                <th>{{ __('ui.total') }}</th>
                <th class="num">{{ $t['count'] }}</th>
                <th class="num">{{ number_format($t['total'], 2) }}</th>
                <th class="num">{{ number_format($t['pending'], 2) }}</th>
                <th class="num">{{ number_format($t['in_payslip'], 2) }}</th>
                <th class="num">{{ number_format($t['paid'], 2) }}</th>
            </tr></tfoot>
        </table>

        <table class="grid">
            <thead><tr>
                <th style="width:2.2rem">#</th>
                <th>{{ __('ui.date') }}</th>
                <th>{{ __('p8.kind') }}</th>
                <th>{{ __('ui.description') }}</th>
                <th class="num">{{ __('ui.amount') }}</th>
                <th>{{ __('ui.status') }}</th>
            </tr></thead>
            <tbody>
                @foreach($rows as $r)
                    <tr>
                        <td>{{ $loop->iteration }}</td>
                        <td>{{ $r->pay_date?->format('d M Y') }}</td>
                        <td>{{ __('p8.kind_'.$r->kind) }}</td>
                        <td>{{ $r->description }}</td>
                        <td class="num">{{ number_format($r->amount, 2) }}</td>
                        <td>{{ __('p8.status_'.$r->status) }}@if($r->paid_on) <span class="muted">{{ $r->paid_on->format('d M Y') }}</span>@endif</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
@endsection
