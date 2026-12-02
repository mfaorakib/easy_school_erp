@extends('printing::sheets.layout', ['landscape' => true])

@section('sheet-styles')
    .reg td,.reg th{padding:0 1px;font-size:7pt;text-align:center}
    .reg th{font-size:7pt}
    .reg th.dow{font-size:5.5pt;font-weight:normal;color:#475569}
    .reg .w-sl{width:6mm}.reg .w-roll{width:8mm}.reg .w-name{width:40mm;padding:0 3px}
    .reg .w-tot{width:10mm}
    .reg td.nm{padding:0 3px;font-size:7.5pt}
    .reg tr.row-blank td{height:7.2mm}
    .reg tr.row-fill td{height:5.2mm}
    .reg .wk{background:#d1d5db}
    .reg .ho{background:#fcd34d}
    .reg .code-A{color:#b91c1c;font-weight:bold}
    .reg .code-L{color:#b45309;font-weight:bold}
    .reg .code-F{color:#1d4ed8;font-weight:bold}
    .reg .code-H{color:#475569}
    .reg tr.foot td{background:#f8fafc;font-weight:bold}
    .legend{margin-top:6px;font-size:8pt;color:#334155}
    .legend .sw{display:inline-block;width:9px;height:9px;border:1px solid #64748b}
    .legend .sw-wk{background:#d1d5db}.legend .sw-ho{background:#fcd34d}
@endsection

@section('sheet')
@php
    $nDays = count($days);
@endphp
<div class="page is-last">
    @include('printing::sheets.header', [
        'doc' => __('p2.attendance_title'),
        'sub' => __('p2.class_section_line', ['class' => $class?->name, 'section' => $section?->name]).' · '.$month_label.' · '.($filled ? __('p2.mode_filled') : __('p2.mode_blank')),
    ])

    @if($truncated)
        <div class="note">{{ __('p2.truncated_note', ['n' => \Modules\Printing\Services\SheetService::CAP]) }}</div>
    @endif

    <table class="grid reg">
        <thead>
            <tr>
                <th class="w-sl" rowspan="2">{{ __('p2.col_serial') }}</th>
                <th class="w-roll" rowspan="2">{{ __('p2.col_roll') }}</th>
                <th class="w-name t-start" rowspan="2">{{ __('p2.col_name') }}</th>
                @foreach($days as $d)
                    <th class="{{ $d['holiday'] !== null ? 'ho' : ($d['weekend'] ? 'wk' : '') }}">{{ $d['day'] }}</th>
                @endforeach
                <th class="w-tot" rowspan="2">{{ __('p2.total_present') }}</th>
                <th class="w-tot" rowspan="2">{{ __('p2.total_absent') }}</th>
                <th class="w-tot" rowspan="2">%</th>
            </tr>
            <tr>
                @foreach($days as $d)
                    <th class="dow {{ $d['holiday'] !== null ? 'ho' : ($d['weekend'] ? 'wk' : '') }}">{{ __('p2.dow_short.'.$d['dow']) }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $row)
                <tr class="{{ $filled ? 'row-fill' : 'row-blank' }}">
                    <td>{{ $loop->iteration }}</td>
                    <td>{{ $row['roll'] ?? '' }}</td>
                    <td class="nm t-start">{{ $row['name'] }}</td>
                    @foreach($days as $d)
                        @php $code = $filled ? ($row['cells'][$d['day']] ?? null) : null; @endphp
                        <td class="{{ $d['holiday'] !== null ? 'ho' : ($d['weekend'] ? 'wk' : '') }} {{ $code ? 'code-'.$code : '' }}">{{ $code }}</td>
                    @endforeach
                    <td>{{ $filled ? $row['present'] : '' }}</td>
                    <td>{{ $filled ? $row['absent'] : '' }}</td>
                    <td>{{ $filled ? ($row['percent'] !== null ? $row['percent'] : '—') : '' }}</td>
                </tr>
            @empty
                <tr><td colspan="{{ $nDays + 6 }}" class="empty">{{ __('p2.no_students') }}</td></tr>
            @endforelse

            @if(count($rows))
                <tr class="foot row-blank">
                    <td colspan="3" class="nm t-start">{{ __('p2.day_present') }}</td>
                    @foreach($days as $d)
                        <td class="{{ $d['holiday'] !== null ? 'ho' : ($d['weekend'] ? 'wk' : '') }}">{{ $filled && ($day_present[$d['day']] + $day_absent[$d['day']]) > 0 ? $day_present[$d['day']] : '' }}</td>
                    @endforeach
                    <td colspan="3"></td>
                </tr>
                <tr class="foot row-blank">
                    <td colspan="3" class="nm t-start">{{ __('p2.day_absent') }}</td>
                    @foreach($days as $d)
                        <td class="{{ $d['holiday'] !== null ? 'ho' : ($d['weekend'] ? 'wk' : '') }}">{{ $filled && ($day_present[$d['day']] + $day_absent[$d['day']]) > 0 ? $day_absent[$d['day']] : '' }}</td>
                    @endforeach
                    <td colspan="3"></td>
                </tr>
            @endif
        </tbody>
    </table>

    <div class="legend">
        <span class="sw sw-wk"></span> {{ __('p2.legend_weekend') }} &nbsp;
        <span class="sw sw-ho"></span> {{ __('p2.legend_holiday') }} &nbsp;|&nbsp;
        P {{ __('p2.status_P') }}, A {{ __('p2.status_A') }}, L {{ __('p2.status_L') }}, F {{ __('p2.status_F') }}, H {{ __('p2.status_H') }}
        &nbsp;|&nbsp; {{ __('p2.working_days', ['n' => $working_days]) }}
        @if($filled)<br>{{ __('p2.present_counts_note') }}@endif
        @if(count($holidays))
            <br>{{ __('p2.holidays_this_month') }}:
            @foreach($holidays as $h){{ $h['day'] }} ({{ $h['holiday'] }})@if(! $loop->last), @endif @endforeach
        @endif
    </div>

    @include('printing::sheets.signatures', ['labels' => [__('p2.sign_class_teacher'), __('p2.sign_head_teacher'), __('p2.date')]])
</div>
@endsection
