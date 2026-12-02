@extends('documents::print.layout', ['title' => $title])

@section('print-styles')
    .pr{background:#fff;max-width:1100px;margin:24px auto;padding:24px 28px;box-shadow:0 14px 36px -18px rgba(2,6,23,.35);border:1px solid #e5e7eb}
    .pr h1{font-size:1.25rem;margin:0 0 4px;color:#1e293b}
    .pr .meta{color:#64748b;font-size:.85rem;margin-bottom:14px}
    .pr .sum{margin:0 0 14px;font-size:.9rem}
    .pr .sum span{display:inline-block;margin-inline-end:18px}
    .pr .hint{margin:0 0 14px;padding:8px 12px;border:1px solid #cbd5e1;background:#f8fafc;font-size:.85rem}
    .pr table{width:100%;border-collapse:collapse;font-size:.85rem}
    .pr th,.pr td{border:1px solid #cbd5e1;padding:.4rem .6rem;text-align:left;vertical-align:top}
    .pr th{background:#f1f5f9;font-weight:700;font-size:.75rem;color:#3730a3}
    .pr td.n,.pr th.n{text-align:right}
    .pr tbody tr:nth-child(even){background:#f8fafc}
    .pr small{color:#475569}
@endsection

@section('documents')
<div class="pr">
    <h1>{{ $title }}</h1>
    <div class="meta">{{ $from->format('d M Y') }} – {{ $to->format('d M Y') }} &middot; {{ __('p6.printed_on', ['date' => now()->format('d M Y, h:i A')]) }}</div>

    <p class="sum">
        <span><strong>{{ __('p6.given') }}:</strong> {{ $totals['given'] }}</span>
        <span><strong>{{ __('p6.taken') }}:</strong> {{ $totals['taken'] }}</span>
        <span><strong>{{ __('p6.received') }}:</strong> {{ $totals['received'] }}</span>
    </p>

    @if($hint['top'])
        <div class="hint">
            {{ __('p6.hint_top', ['name' => $hint['top']['staff']->displayName(), 'n' => $hint['top']['given']]) }}
            &middot; {{ __('p6.hint_average', ['n' => $hint['average']]) }}
            @if($hint['never']) &middot; {{ __('p6.hint_never', ['n' => $hint['never']]) }}@endif
        </div>
    @endif

    <table>
        <thead>
            <tr>
                <th class="n">#</th>
                <th>{{ __('ui.teacher') }}</th>
                <th class="n">{{ __('p6.given') }}</th>
                <th class="n">{{ __('p6.taken') }}</th>
                <th class="n">{{ __('p6.received') }}</th>
                <th class="n">{{ __('p6.net') }}</th>
                <th class="n">{{ __('p6.share') }}</th>
                <th>{{ __('p6.by_class') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $r)
                <tr>
                    <td class="n">{{ $loop->iteration }}</td>
                    <td>{{ $r['staff']->displayName() }}</td>
                    <td class="n"><strong>{{ $r['given'] }}</strong></td>
                    <td class="n">{{ $r['taken'] }}</td>
                    <td class="n">{{ $r['received'] }}</td>
                    <td class="n">{{ $r['net'] > 0 ? '+' : '' }}{{ $r['net'] }}</td>
                    <td class="n">{{ $r['share'] }}%</td>
                    <td>
                        @foreach($r['classes'] as $name => $c)
                            <small>{{ $name }}: {{ __('p6.class_split', ['given' => $c['given'], 'received' => $c['received']]) }}</small><br>
                        @endforeach
                    </td>
                </tr>
            @empty
                <tr><td colspan="8">{{ __('ui.no_records') }}</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
