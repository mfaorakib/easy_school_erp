@extends('documents::print.layout', ['title' => $title])

@section('print-styles')
    .exptable{background:#fff;max-width:1100px;margin:24px auto;padding:24px 28px;box-shadow:0 14px 36px -18px rgba(2,6,23,.35);border:1px solid #e5e7eb}
    .exptable h1{font-size:1.2rem;margin:0 0 4px;color:#1e293b}
    .exptable .meta{color:#64748b;font-size:.82rem;margin-bottom:14px}
    .exptable table{width:100%;border-collapse:collapse;font-size:.85rem}
    .exptable th,.exptable td{border:1px solid #cbd5e1;padding:.4rem .6rem;text-align:left}
    .exptable th{background:#f1f5f9;font-weight:700;text-transform:uppercase;font-size:.72rem;letter-spacing:.03em;color:#3730a3}
    .exptable tbody tr:nth-child(even){background:#f8fafc}
@endsection

@section('documents')
<div class="exptable">
    <h1>{{ $title }}</h1>
    <div class="meta">{{ now()->format('d M Y, h:i A') }} &middot; {{ count($rows) }} {{ __('ui.records') }}</div>
    <table>
        <thead>
            <tr>
                @foreach($headers as $h)
                    <th>{{ $h }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $row)
                <tr>
                    @foreach($row as $cell)
                        <td>{{ $cell }}</td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="{{ count($headers) }}">{{ __('ui.no_records') }}</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
