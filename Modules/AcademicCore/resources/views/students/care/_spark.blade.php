{{--
    A tiny line chart of a measurement over time (no library): $values = numbers oldest first, $labels = the same
    count of captions ("12 Dec 2026"), $title = what it is ("Weight, kg"). One reading draws nothing - the table has it.
--}}
@php
    $n = count($values);
    $w = 300; $h = 72; $pad = 8;
    if ($n >= 2) {
        $min = min($values); $max = max($values); $range = ($max - $min) ?: 1;
        $pts = [];
        foreach (array_values($values) as $i => $v) {
            $pts[] = [round($pad + $i * ($w - 2 * $pad) / ($n - 1), 1), round($h - $pad - (($v - $min) / $range) * ($h - 2 * $pad), 1)];
        }
    }
@endphp
@if($n >= 2)
    <figure style="margin:0">
        <figcaption class="ui-cell-sub" style="margin-bottom:.2rem">{{ $title }}</figcaption>
        <svg viewBox="0 0 {{ $w }} {{ $h }}" style="width:100%;max-width:420px;height:auto;display:block" role="img" aria-label="{{ $title }}">
            <polyline points="{{ collect($pts)->map(fn ($p) => $p[0].','.$p[1])->implode(' ') }}" fill="none" stroke="var(--primary)" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" />
            @foreach($pts as $i => $p)
                <circle cx="{{ $p[0] }}" cy="{{ $p[1] }}" r="3.5" fill="var(--primary)"><title>{{ $labels[$i] ?? '' }}: {{ $values[$i] }}</title></circle>
            @endforeach
        </svg>
    </figure>
@endif
