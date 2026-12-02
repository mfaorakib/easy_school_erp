@php
    $s = $d['summary'];
    $scopeTitle = $ctx->isAllYears() ? __('p5.all_years') : $ctx->yearTitle($ctx->yearId);
    $canMarksheet = Route::has('printing.marksheet.generate') && auth()->user()?->can('printing.use');
    $num = fn ($n) => $n === null ? '—' : rtrim(rtrim(number_format((float) $n, 2), '0'), '.');
@endphp

<div class="card">
    <h3 class="sp-sec-title">{{ $scopeTitle }}</h3>
    <div class="stat-grid">
        <div class="stat"><div class="n">{{ (int) $s->n }}</div><div class="l">{{ __('p5.exams_taken') }}</div></div>
        <div class="stat"><div class="n">{{ (int) $s->passed }}</div><div class="l">{{ __('p5.passed') }}</div></div>
        <div class="stat"><div class="n">{{ (int) $s->n - (int) $s->passed }}</div><div class="l">{{ __('p5.failed') }}</div></div>
        <div class="stat"><div class="n">{{ $s->best_gpa === null ? '—' : number_format((float) $s->best_gpa, 2) }}</div><div class="l">{{ __('p5.best_gpa') }}</div></div>
        <div class="stat"><div class="n">{{ $s->avg_gpa === null ? '—' : number_format((float) $s->avg_gpa, 2) }}</div><div class="l">{{ __('p5.avg_gpa') }}</div></div>
    </div>
</div>

<x-ui.table :paginator="$d['results']" :title="__('p5.exam_results').' — '.$scopeTitle" :per-page="false" :empty="__('p5.no_results')">
    <x-slot:head>
        <th>{{ __('p5.exam') }}</th><th>{{ __('p5.academic_year') }}</th><th>{{ __('p5.class') }}</th>
        <th class="col-num">{{ __('p5.marks') }}</th><th class="col-num">{{ __('p5.gpa') }}</th><th>{{ __('p5.grade') }}</th><th>{{ __('p5.result') }}</th><th class="col-num">{{ __('p5.position') }}</th><th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>
    @foreach($d['results'] as $r)
        <x-ui.tr :loop="$loop" :class="$d['selected'] && $d['selected']->id === $r->id ? 'is-picked' : ''">
            <td><div class="ui-cell-title">{{ $d['examNames'][$r->exam_id] ?? '—' }}</div></td>
            <td>{{ $ctx->yearTitle((int) $r->academic_year_id) }}</td>
            <td>{{ $d['classNames'][$r->class_id] ?? '—' }} · {{ $d['sectionNames'][$r->section_id] ?? '—' }}</td>
            <td class="col-num">{{ $num($r->total_marks) }} / {{ $num($r->total_full_mark) }}</td>
            <td class="col-num">{{ number_format((float) $r->gpa, 2) }}</td>
            <td>{{ $r->grade ?: '—' }}</td>
            <td><x-ui.badge :tone="$r->is_pass ? 'success' : 'danger'" :label="$r->is_pass ? __('p5.pass') : __('p5.fail')" /></td>
            <td class="col-num">{{ $r->position ?? '—' }}</td>
            <td class="ui-actions-cell">
                <div class="ui-actions">
                    <a class="ui-act is-view" href="{{ request()->fullUrlWithQuery(['exam' => $r->exam_id, 'res_page' => $d['results']->currentPage()]) }}#sp-marks" title="{{ __('p5.show_marks') }}"><i class="fa-solid fa-list-check" aria-hidden="true"></i><span>{{ __('p5.show_marks') }}</span></a>
                    @if(Route::has('exam.progressReport.show'))
                        <a class="ui-act is-extra" href="{{ route('exam.progressReport.show', ['exam' => $r->exam_id, 'result' => $r->id]) }}" target="_blank" title="{{ __('p5.progress_report') }}"><i class="fa-solid fa-file-lines" aria-hidden="true"></i><span>{{ __('p5.progress_report') }}</span></a>
                    @endif
                    @if($canMarksheet)
                        <form method="POST" action="{{ route('printing.marksheet.generate') }}" target="_blank">
                            @csrf
                            <input type="hidden" name="exam_id" value="{{ $r->exam_id }}">
                            <input type="hidden" name="holder_ids[]" value="{{ $student->id }}">
                            <button type="submit" class="ui-act is-extra" title="{{ __('p5.marksheet') }}"><i class="fa-solid fa-print" aria-hidden="true"></i><span>{{ __('p5.marksheet') }}</span></button>
                        </form>
                    @endif
                </div>
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>

<div id="sp-marks"></div>
@if($d['selected'])
    <x-ui.table :title="__('p5.subject_marks').' — '.$d['selectedName']" :empty="__('p5.no_marks')">
        <x-slot:head>
            <th>{{ __('p5.subject') }}</th><th class="col-num">{{ __('p5.theory') }}</th><th class="col-num">{{ __('p5.practical') }}</th>
            <th class="col-num">{{ __('p5.obtained') }}</th><th class="col-num">{{ __('p5.full_marks') }}</th><th>{{ __('p5.result') }}</th>
        </x-slot:head>
        @foreach($d['marks'] as $m)
            <x-ui.tr :loop="$loop">
                <td><div class="ui-cell-title">{{ $m['subject'] }}</div></td>
                <td class="col-num">{{ $m['absent'] ? '—' : $num($m['theory']) }}</td>
                <td class="col-num">{{ $m['has_practical'] && ! $m['absent'] ? $num($m['practical']) : '—' }}</td>
                <td class="col-num"><b>{{ $m['absent'] ? '—' : $num($m['obtained']) }}</b></td>
                <td class="col-num">{{ $m['full'] > 0 ? $num($m['full']) : '—' }}</td>
                <td>
                    @if($m['absent'])<x-ui.badge tone="warning" :label="__('p5.absent')" />
                    @elseif($m['passed'] === null)—
                    @else<x-ui.badge :tone="$m['passed'] ? 'success' : 'danger'" :label="$m['passed'] ? __('p5.pass') : __('p5.fail')" />@endif
                </td>
            </x-ui.tr>
        @endforeach
    </x-ui.table>
@endif
