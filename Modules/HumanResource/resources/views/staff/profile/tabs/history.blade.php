@php
    $t = $d['tenure'];
@endphp

<div class="tp-split">
    <div class="card">
        <h3 class="tp-sec-title"><i class="fa-solid fa-briefcase" aria-hidden="true"></i> {{ __('p11.employment') }}</h3>
        <ul class="tp-list">
            <li><span>{{ __('a2.date_of_joining') }}</span><b>{{ optional($staff->date_of_joining)->format('d M Y') ?? '—' }}</b></li>
            <li><span>{{ __('p11.tenure') }}</span><b>@if($t){{ __('p11.tenure_value', ['y' => $t['years'], 'm' => $t['months']]) }}@else — @endif</b></li>
            <li><span>{{ __('a2.designation') }}</span><b>{{ optional($staff->designation)->title ?? '—' }}</b></li>
            <li><span>{{ __('a2.department') }}</span><b>{{ optional($staff->department)->name ?? '—' }}</b></li>
            @if($d['shift'])
                <li><span>{{ __('p11.shift') }}</span><b>{{ $d['shift']->name }} <span class="ui-cell-sub" dir="ltr">{{ $d['shift']->timeLabel() }}</span></b></li>
            @endif
            <li><span>{{ __('ui.status') }}</span>
                <b>@if($staff->leaving_date && $staff->leaving_date->isPast()){{ __('a2.left_on', ['date' => $staff->leaving_date->format('d M Y')]) }}@else{{ __('a2.currently_employed') }}@endif</b></li>
            @if($staff->leaving_date && $staff->leaving_date->isFuture())
                <li><span>{{ __('p11.leaving_planned') }}</span><b>{{ $staff->leaving_date->format('d M Y') }}</b></li>
            @endif
        </ul>
    </div>
    <div class="card">
        <h3 class="tp-sec-title"><i class="fa-solid fa-person-walking-luggage" aria-hidden="true"></i> {{ __('p11.resignations') }}</h3>
        @if($d['resignations']->isEmpty())
            <x-ui.empty :text="__('p11.no_resignation')" icon="fa-person-walking-luggage" />
        @else
            <ul class="tp-list">
                @foreach($d['resignations'] as $r)
                    <li>
                        <span>{{ $r->intended_last_day?->format('d M Y') }}<div class="sub">{{ \Illuminate\Support\Str::limit($r->reason, 80) }}</div></span>
                        <x-ui.badge :status="$r->status" />
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</div>

@if($d['logs'])
<x-ui.table :paginator="$d['logs']" :title="__('p11.change_log')" :per-page="false" :empty="__('p11.no_changes')">
    <x-slot:head>
        <th>{{ __('ui.date') }}</th><th>{{ __('p11.change') }}</th><th>{{ __('p11.changed_by') }}</th>
    </x-slot:head>
    @foreach($d['logs'] as $c)
        <x-ui.tr :loop="$loop">
            <td>{{ $c['log']->created_at?->format('d M Y H:i') }}</td>
            <td>
                @foreach($c['items'] as $item)
                    <div>{{ __('p11.chg_'.$item['key']) }}@if($item['value'] !== null): <b>{{ $item['value'] }}</b>@endif</div>
                @endforeach
            </td>
            <td>{{ $c['log']->causer_name ?: '—' }}</td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
<p class="tp-note">{{ __('p11.change_log_note') }}</p>
@endif
