{{--
    One fee due notice. Needs: $n (a notice from SheetService::dueNotices), $compact (three to a page),
    $due_by (Carbon|null), $today (Carbon), $cur (currency symbol).
--}}
@php
    $money = fn ($v) => number_format((float) $v, 2);
    $classLine = trim(($n['class'] ?? '').($n['section'] ? ' / '.$n['section'] : ''));
@endphp
<div class="notice {{ $compact ? 't3' : 't1' }}">
    <table class="nh">
        <tr>
            <td class="l t-start">
                <div class="school">{{ \App\Support\School::name() }}</div>
                <div class="ttl">{{ __('p2.due_notice_heading') }}</div>
            </td>
            <td class="r t-end">{{ __('p2.date') }}: {{ \Modules\Printing\Services\SheetService::fmtDate($today) }}</td>
        </tr>
    </table>

    <table class="ni">
        <tr>
            <td><span class="k">{{ __('p2.student') }}:</span> <b>{{ $n['student_name'] }}</b></td>
            <td><span class="k">{{ __('p2.class') }}:</span> {{ $classLine ?: '—' }}</td>
            <td><span class="k">{{ __('p2.col_roll') }}:</span> {{ $n['roll'] ?? '—' }}</td>
            <td><span class="k">{{ __('p2.col_admission_no') }}:</span> {{ $n['admission_no'] ?? '—' }}</td>
        </tr>
    </table>

    <p class="msg">
        <b>{{ $n['guardian'] ? __('p2.notice_dear', ['name' => $n['guardian']]) : __('p2.notice_dear_guardian') }}</b><br>
        {{ __('p2.notice_body', ['student' => $n['student_name'], 'amount' => $cur.$money($n['total_due'])]) }}
    </p>

    <table class="grid items">
        <thead>
            <tr>
                <th>{{ __('p2.fee') }}</th>
                <th class="n">{{ __('p2.amount') }}</th>
                <th class="n">{{ __('p2.discount') }}</th>
                <th class="n">{{ __('p2.paid') }}</th>
                <th class="n">{{ __('p2.due') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach($n['lines'] as $line)
                <tr>
                    <td>{{ $line['fee'] }}</td>
                    <td class="n">{{ $money($line['amount']) }}</td>
                    <td class="n">{{ $money($line['discount']) }}</td>
                    <td class="n">{{ $money($line['paid']) }}</td>
                    <td class="n">{{ $money($line['due']) }}</td>
                </tr>
            @endforeach
            <tr class="tot">
                <td colspan="4" class="n"><b>{{ __('p2.total_due') }}</b></td>
                <td class="n"><b>{{ $cur }}{{ $money($n['total_due']) }}</b></td>
            </tr>
        </tbody>
    </table>

    <table class="nf">
        <tr>
            <td class="l t-start" style="width:52%">
                {{ __('p2.pay_by') }}:
                @if($due_by)<b>{{ \Modules\Printing\Services\SheetService::fmtDate($due_by) }}</b>@else<span class="blank">________________</span>@endif
            </td>
            <td class="gap" style="width:8%"></td>
            <td class="gap" style="width:40%"></td>
        </tr>
        <tr>
            <td></td>
            <td></td>
            <td class="sg">{{ __('p2.sign_accounts') }}</td>
        </tr>
    </table>
</div>
