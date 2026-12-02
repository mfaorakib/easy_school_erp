@php($rtl = data_get(config('locales.available'), app()->getLocale().'.rtl', false))
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('p7.title_report') }}</title>
    <style>
        body{margin:0;color:#0f172a;font-size:12px}
        .bar{display:flex;flex-wrap:wrap;gap:.5rem;align-items:center;justify-content:space-between;background:#111827;color:#fff;padding:.7rem 1rem}
        .bar a,.bar button{border:0;border-radius:8px;padding:.5rem 1rem;font-weight:600;cursor:pointer;text-decoration:none;color:#fff;background:#4f46e5;font-size:.9rem}
        .bar a.pdf{background:#047857}
        .sheet{max-width:1100px;margin:0 auto;padding:16px}
        h1{font-size:18px;margin:0 0 2px}
        h2{font-size:14px;margin:18px 0 6px}
        .meta{color:#475569;margin-bottom:10px}
        table{width:100%;border-collapse:collapse}
        th,td{border:1px solid #cbd5e1;padding:4px 6px;text-align:left;vertical-align:top}
        th{background:#f1f5f9;font-size:11px}
        td.n,th.n{text-align:right}
        .never td{background:#fee2e2}
        .stale td{background:#fef3c7}
        .sum td{border:0;padding:2px 14px 2px 0}
        @media print{.bar{display:none} .sheet{padding:0}}
    </style>
</head>
<body>
@unless($pdf)
    <div class="bar">
        <strong>{{ __('p7.title_report') }}</strong>
        <span>
            <a class="pdf" href="{{ route('homework.notebook.report.print', array_merge(request()->query(), ['pdf' => 1])) }}">{{ __('ui.download_pdf') }}</a>
            <button type="button" onclick="window.print()">{{ __('ui.print') }}</button>
        </span>
    </div>
@endunless
<div class="sheet">
    <h1>{{ $school }} — {{ __('p7.title_report') }}</h1>
    <div class="meta">
        {{ $year }}
        @if($filters['from'] || $filters['to']) · {{ $filters['from'] ? \Illuminate\Support\Carbon::parse($filters['from'])->format('d M Y') : '…' }} – {{ $filters['to'] ? \Illuminate\Support\Carbon::parse($filters['to'])->format('d M Y') : '…' }}@endif
        @if($classFilter) · {{ $classFilter }}@endif
        · {{ __('p7.gap_days') }}: {{ $days }}
        · {{ now()->format('d M Y, h:i A') }}
    </div>

    @php($sum = $coverage['summary'])
    <table class="sum"><tr>
        <td><b>{{ __('p7.total_checks') }}:</b> {{ $sum['checks'] }}</td>
        <td><b>{{ __('p7.teachers_active') }}:</b> {{ $sum['teachers'] }}</td>
        <td><b>{{ __('p7.never_checked') }}:</b> {{ $sum['never'] }}</td>
        <td><b>{{ __('p7.not_in_days', ['days' => $days]) }}:</b> {{ $sum['stale'] }}</td>
    </tr></table>

    <h2>{{ __('p7.report_gaps', ['days' => $days]) }}</h2>
    <table>
        <thead><tr>
            <th>#</th><th>{{ __('ui.class') }}</th><th>{{ __('ui.section') }}</th><th>{{ __('ui.subject') }}</th><th>{{ __('ui.teacher') }}</th>
            <th class="n">{{ __('p7.checks') }}</th><th>{{ __('p7.last_checked') }}</th><th>{{ __('p7.days_since') }}</th><th>{{ __('ui.status') }}</th>
        </tr></thead>
        <tbody>
        @forelse($coverage['gaps'] as $i => $g)
            <tr class="{{ $g['status'] === 'ok' ? '' : $g['status'] }}">
                <td>{{ $i + 1 }}</td>
                <td>{{ $g['class'] }}</td><td>{{ $g['section'] }}</td><td>{{ $g['subject'] }}</td>
                <td>{{ $g['teachers'] ? implode(', ', $g['teachers']) : '—' }}</td>
                <td class="n">{{ $g['checks'] }}</td>
                <td>{{ $g['last_check_date'] ? \Illuminate\Support\Carbon::parse($g['last_check_date'])->format('d M Y') : '—' }}</td>
                <td>{{ $g['days_since'] ?? '—' }}</td>
                <td>{{ __('p7.gap_'.$g['status'], ['days' => $days]) }}</td>
            </tr>
        @empty
            <tr><td colspan="9">{{ __('p7.no_tracked') }}</td></tr>
        @endforelse
        </tbody>
    </table>

    <h2>{{ __('p7.report_by_teacher') }}</h2>
    <table>
        <thead><tr>
            <th>#</th><th>{{ __('ui.teacher') }}</th><th class="n">{{ __('p7.checks') }}</th><th class="n">{{ __('p7.students_checked') }}</th>
            <th>{{ __('p7.what_checked') }}</th><th>{{ __('p7.last_checked') }}</th>
        </tr></thead>
        <tbody>
        @forelse($coverage['teachers'] as $i => $t)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td>{{ $t['name'] }}</td>
                <td class="n">{{ $t['checks'] }}</td>
                <td class="n">{{ $t['students_checked'] }}</td>
                <td>{{ implode('; ', array_slice($t['targets'], 0, 6)) }}@if(count($t['targets']) > 6) …@endif</td>
                <td>{{ $t['last_check_date'] ? \Illuminate\Support\Carbon::parse($t['last_check_date'])->format('d M Y') : '—' }}</td>
            </tr>
        @empty
            <tr><td colspan="6">{{ __('p7.no_checks_in_range') }}</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
</body>
</html>
