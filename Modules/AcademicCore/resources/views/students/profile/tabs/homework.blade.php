@php
    $c = $d['counts'];
    $scopeTitle = $ctx->isAllYears() ? __('p5.all_years') : $ctx->yearTitle($ctx->yearId);
    $tone = ['pending' => 'warning', 'overdue' => 'danger', 'marked' => 'info', 'complete' => 'success'];
    $nb = $d['notebooks'];
    $nbTone = ['checked' => 'success', 'incomplete' => 'warning', 'not_submitted' => 'danger', 'absent' => 'muted'];
@endphp

<div class="card">
    <h3 class="sp-sec-title">{{ __('p5.homework') }} — {{ $scopeTitle }}</h3>
    <div class="stat-grid">
        <div class="stat"><div class="n">{{ (int) $c->assigned }}</div><div class="l">{{ __('p5.hw_assigned') }}</div></div>
        <div class="stat"><div class="n">{{ (int) $c->marked }}</div><div class="l">{{ __('p5.hw_marked') }}</div></div>
        <div class="stat"><div class="n">{{ (int) $c->complete }}</div><div class="l">{{ __('p5.hw_complete') }}</div></div>
        <div class="stat"><div class="n">{{ (int) $c->pending }}</div><div class="l">{{ __('p5.hw_pending') }}</div></div>
        <div class="stat"><div class="n {{ (int) $c->overdue > 0 ? 'col-due' : '' }}">{{ (int) $c->overdue }}</div><div class="l">{{ __('p5.hw_overdue') }}</div></div>
    </div>
    <p class="sp-note">{{ __('p5.hw_note') }}</p>
</div>

<x-ui.table :paginator="$d['list']" :title="__('p5.homework_list')" :per-page="false" :empty="__('p5.no_homework')">
    <x-slot:filters>
        <input type="hidden" name="tab" value="homework">
        <input type="hidden" name="year" value="{{ $ctx->isAllYears() ? 'all' : $ctx->yearId }}">
        <x-form.select name="hw_status" :options="collect(\Modules\AcademicCore\Services\StudentProfile\HomeworkTab::STATUSES)->mapWithKeys(fn ($s) => [$s => __('p5.hw_state_'.$s)])->all()" :value="$d['hwStatus']" :placeholder="__('p5.all_statuses')" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('p5.title') }}</th><th>{{ __('p5.subject') }}</th><th>{{ __('p5.given') }}</th><th>{{ __('p5.due_date') }}</th><th>{{ __('ui.status') }}</th><th class="col-num">{{ __('p5.marks') }}</th><th>{{ __('p5.teacher_comment') }}</th>
    </x-slot:head>
    @foreach($d['list'] as $h)
        <x-ui.tr :loop="$loop">
            <td><div class="ui-cell-title">{{ $h['title'] }}</div>@if($ctx->isAllYears())<div class="ui-cell-sub">{{ $h['year'] }}</div>@endif</td>
            <td>
                {{ $h['subject'] }}
                @if($h['teacher'])<div class="ui-cell-sub">{{ $h['teacher'] }}</div>@endif
            </td>
            <td>{{ $h['given']?->format('d M Y') ?? '—' }}</td>
            <td>{{ $h['due']?->format('d M Y') ?? '—' }}</td>
            <td><x-ui.badge :tone="$tone[$h['state']] ?? 'muted'" :label="__('p5.hw_state_'.$h['state'])" /></td>
            <td class="col-num">{{ $h['marks'] !== null ? rtrim(rtrim(number_format((float) $h['marks'], 2), '0'), '.') : '—' }}@if($h['out_of'] !== null && (float) $h['out_of'] > 0) / {{ rtrim(rtrim(number_format((float) $h['out_of'], 2), '0'), '.') }}@endif</td>
            <td>{{ $h['comment'] ?: '—' }}</td>
        </x-ui.tr>
    @endforeach
</x-ui.table>

@if($nb !== null)
    <div class="card">
        <h3 class="sp-sec-title"><i class="fa-solid fa-book-journal-whills" aria-hidden="true"></i> {{ __('p5.notebooks') }} — {{ $scopeTitle }}</h3>
        <div class="stat-grid">
            <div class="stat"><div class="n">{{ $nb['total'] }}</div><div class="l">{{ __('p5.nb_checks') }}</div></div>
            @foreach($nb['byStatus'] as $status => $n)
                <div class="stat"><div class="n">{{ $n }}</div><div class="l">{{ $nb['statusLabels'][$status] }}</div></div>
            @endforeach
        </div>
    </div>

    <x-ui.table :paginator="$nb['list']" :title="__('p5.notebook_checks')" :per-page="false" :empty="__('p5.no_notebooks')">
        <x-slot:head>
            <th>{{ __('ui.date') }}</th><th>{{ __('p5.subject') }}</th><th>{{ __('p5.nb_kind') }}</th><th>{{ __('ui.status') }}</th><th class="col-num">{{ __('p5.marks') }}</th><th>{{ __('p5.remarks') }}</th>
        </x-slot:head>
        @foreach($nb['list'] as $n)
            <x-ui.tr :loop="$loop">
                <td>{{ $n['date']?->format('d M Y') ?? '—' }}</td>
                <td>{{ $n['subject'] }}@if($n['teacher'])<div class="ui-cell-sub">{{ $n['teacher'] }}</div>@endif</td>
                <td>{{ $n['kind'] }}</td>
                <td><x-ui.badge :tone="$nbTone[$n['status']] ?? 'muted'" :label="$n['status_label']" /></td>
                <td class="col-num">{{ $n['marks'] !== null ? rtrim(rtrim(number_format((float) $n['marks'], 2), '0'), '.') : '—' }}@if($n['grade']) · {{ $n['grade'] }}@endif</td>
                <td>{{ $n['remark'] ?: '—' }}</td>
            </x-ui.tr>
        @endforeach
    </x-ui.table>
@endif
