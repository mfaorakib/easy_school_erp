@if(! $d['member'])
    <div class="card"><x-ui.empty :text="__('p5.no_library_member')" icon="fa-book" /></div>
@else
@php
    $s = $d['summary'];
    $money = fn ($n) => number_format((float) $n, 2);
@endphp

<div class="card">
    <h3 class="sp-sec-title">{{ __('p5.library') }}</h3>
    <div class="stat-grid">
        <div class="stat"><div class="n">{{ (int) $s->issued }}</div><div class="l">{{ __('p5.lib_issued') }}</div></div>
        <div class="stat"><div class="n">{{ (int) $s->still_out }}</div><div class="l">{{ __('p5.lib_out') }}</div></div>
        <div class="stat"><div class="n {{ (int) $s->overdue > 0 ? 'col-due' : '' }}">{{ (int) $s->overdue }}</div><div class="l">{{ __('p5.lib_overdue') }}</div></div>
        <div class="stat"><div class="n">{{ $money($s->fines) }}</div><div class="l">{{ __('p5.lib_fines') }}</div></div>
        <div class="stat"><div class="n {{ (float) $s->fines_due > 0 ? 'col-due' : '' }}">{{ $money($s->fines_due) }}</div><div class="l">{{ __('p5.lib_fines_due') }}</div></div>
    </div>
</div>

<x-ui.table :title="__('p5.lib_current')" :empty="__('p5.lib_none_out')">
    <x-slot:head>
        <th>{{ __('p5.book') }}</th><th>{{ __('p5.issued_on') }}</th><th>{{ __('p5.due_date') }}</th><th>{{ __('ui.status') }}</th><th class="col-num">{{ __('p5.fine') }}</th>
    </x-slot:head>
    @foreach($d['out'] as $i)
        @php($late = $i->due_date && $i->due_date->toDateString() < $d['today'])
        <x-ui.tr :loop="$loop">
            <td><div class="ui-cell-title">{{ $i->book?->title ?? '—' }}</div></td>
            <td>{{ $i->issue_date?->format('d M Y') }}</td>
            <td>{{ $i->due_date?->format('d M Y') }}</td>
            <td><x-ui.badge :tone="$late ? 'danger' : 'warning'" :label="$late ? __('p5.lib_overdue') : __('p5.lib_out')" /></td>
            <td class="col-num">{{ (float) $i->fine > 0 ? $money($i->fine) : '—' }}</td>
        </x-ui.tr>
    @endforeach
</x-ui.table>

<x-ui.table :paginator="$d['history']" :title="__('p5.lib_history')" :per-page="false" :empty="__('p5.lib_no_history')">
    <x-slot:head>
        <th>{{ __('p5.book') }}</th><th>{{ __('p5.issued_on') }}</th><th>{{ __('p5.returned_on') }}</th><th class="col-num">{{ __('p5.fine') }}</th><th>{{ __('p5.fine_collected') }}</th>
    </x-slot:head>
    @foreach($d['history'] as $i)
        <x-ui.tr :loop="$loop">
            <td><div class="ui-cell-title">{{ $i->book?->title ?? '—' }}</div></td>
            <td>{{ $i->issue_date?->format('d M Y') }}</td>
            <td>{{ $i->return_date?->format('d M Y') ?? '—' }}</td>
            <td class="col-num">{{ (float) $i->fine > 0 ? $money($i->fine) : '—' }}</td>
            <td>@if((float) $i->fine > 0)<x-ui.badge :tone="$i->fine_collected ? 'success' : 'danger'" :label="$i->fine_collected ? __('p5.yes') : __('p5.no')" />@else — @endif</td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endif
