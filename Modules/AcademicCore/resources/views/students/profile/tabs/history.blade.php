<x-ui.table :title="__('p5.class_history')" :empty="__('p5.no_history')">
    <x-slot:head>
        <th>{{ __('p5.academic_year') }}</th><th>{{ __('p5.class') }}</th><th>{{ __('p5.section') }}</th><th class="col-num">{{ __('p5.roll') }}</th><th>{{ __('ui.status') }}</th>
    </x-slot:head>
    @foreach($d['records'] as $r)
        <x-ui.tr :loop="$loop">
            <td><div class="ui-cell-title">{{ $ctx->yearTitle((int) $r->academic_year_id) }}</div></td>
            <td>{{ $ctx->className($r->class_id) }}</td>
            <td>{{ $ctx->sectionName($r->section_id) }}</td>
            <td class="col-num">{{ $r->roll_no ?? '—' }}</td>
            <td>
                @if($r->is_graduate)<x-ui.badge tone="success" :label="__('p5.graduated')" />
                @elseif($r->is_promote)<x-ui.badge tone="info" :label="__('p5.promoted_out')" />
                @else<x-ui.badge tone="warning" :label="__('p5.current')" />@endif
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>

<x-ui.table :paginator="$d['promotions']" :title="__('p5.promotions')" :per-page="false" :empty="__('p5.no_promotions')">
    <x-slot:head>
        <th>{{ __('ui.date') }}</th><th>{{ __('p5.from') }}</th><th>{{ __('p5.to') }}</th><th>{{ __('p5.rolls') }}</th><th>{{ __('p5.result') }}</th>
    </x-slot:head>
    @foreach($d['promotions'] as $p)
        <x-ui.tr :loop="$loop">
            <td>{{ $p->created_at?->format('d M Y') }}</td>
            <td>
                <div class="ui-cell-title">{{ $d['promoClasses'][$p->previous_class_id] ?? '—' }} · {{ $d['promoSections'][$p->previous_section_id] ?? '—' }}</div>
                <div class="ui-cell-sub">{{ $ctx->yearTitle((int) $p->previous_year_id) }}</div>
            </td>
            <td>
                <div class="ui-cell-title">{{ $d['promoClasses'][$p->current_class_id] ?? '—' }} · {{ $d['promoSections'][$p->current_section_id] ?? '—' }}</div>
                <div class="ui-cell-sub">{{ $ctx->yearTitle((int) $p->current_year_id) }}</div>
            </td>
            <td>{{ $p->previous_roll_no ?? '—' }} → {{ $p->current_roll_no ?? '—' }}</td>
            <td>@if($p->result_status)<x-ui.badge :status="$p->result_status" />@else — @endif</td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
