@php
    $cur = $ctx->currentRecord;
    $guardian = $student->guardian;
    $guardianPhone = $guardian?->guardian_mobile ?: ($guardian?->father_mobile ?: $guardian?->mother_mobile);
    $guardianName = $guardian?->guardian_name ?: ($guardian?->father_name ?: $guardian?->mother_name);
    $tabUrl = fn (string $key, array $extra = []) => route('academic.students.show', ['student' => $student, 'tab' => $key] + $extra + $ctx->carry());
@endphp

<div class="card sp-hero">
    <div class="sp-hero-main">
        @if($photoUrl)
            <img class="sp-photo" src="{{ $photoUrl }}" alt="{{ $student->full_name }}">
        @else
            <span class="ui-avatar" style="width:84px;height:84px;font-size:1.9rem;flex-shrink:0">{{ \App\Support\School::initial($student->full_name) }}</span>
        @endif
        <div class="sp-hero-info">
            <h2>{{ $student->full_name }}</h2>
            <ul class="sp-facts">
                <li><x-ui.badge :status="$student->is_active ? 'active' : 'inactive'" :label="$student->is_active ? __('ui.active') : __('ui.inactive')" /></li>
                <li><i class="fa-solid fa-hashtag" aria-hidden="true"></i>{{ __('p5.admission_no') }} <b>{{ $student->admission_no }}</b></li>
                @if($cur)
                    <li><i class="fa-solid fa-school" aria-hidden="true"></i>{{ __('p5.class') }} <b>{{ $ctx->className($cur->class_id) }}</b></li>
                    <li><i class="fa-solid fa-layer-group" aria-hidden="true"></i>{{ __('p5.section') }} <b>{{ $ctx->sectionName($cur->section_id) }}</b></li>
                    <li><i class="fa-solid fa-list-ol" aria-hidden="true"></i>{{ __('p5.roll') }} <b>{{ $cur->roll_no ?? '—' }}</b></li>
                @endif
                @if($guardianName || $guardianPhone)
                    <li><i class="fa-solid fa-user-shield" aria-hidden="true"></i>{{ __('p5.guardian') }} <b>{{ $guardianName ?: '—' }}</b>
                        @if($guardianPhone)<a href="tel:{{ preg_replace('/[^0-9+]/', '', $guardianPhone) }}" dir="ltr">· {{ $guardianPhone }}</a>@endif
                    </li>
                @endif
            </ul>
        </div>
    </div>

    <div class="sp-actions no-print">
        @if(Route::has('fees.collect.index') && in_array('fees', $ctx->visibleTabs, true))
            @can('fees.collect')
                <a class="btn btn-success" href="{{ route('fees.collect.index', ['student_id' => $student->id]) }}"><i class="fa-solid fa-hand-holding-dollar" aria-hidden="true"></i>{{ __('p5.act_collect') }}</a>
            @endcan
        @endif
        @if(Route::has('documents.idCards.index'))
            @can('documents.generate')
                <a class="btn btn-ghost" href="{{ route('documents.idCards.index') }}"><i class="fa-solid fa-id-badge" aria-hidden="true"></i>{{ __('p5.act_id_card') }}</a>
            @endcan
        @endif
        @if(Route::has('printing.invoice.generate'))
            @can('printing.use')
                <form method="POST" action="{{ route('printing.invoice.generate') }}" target="_blank">
                    @csrf
                    <input type="hidden" name="holder_ids[]" value="{{ $student->id }}">
                    <button type="submit" class="btn btn-ghost"><i class="fa-solid fa-file-invoice-dollar" aria-hidden="true"></i>{{ __('p5.act_fee_statement') }}</button>
                </form>
            @endcan
        @endif
        <button type="button" class="btn btn-ghost" onclick="window.print()"><i class="fa-solid fa-print" aria-hidden="true"></i>{{ __('p5.act_print_profile') }}</button>
    </div>
</div>

@if($kpis)
    <div class="stat-grid sp-kpis">
        @foreach($kpis as $k)
            @php($href = ($k['tab'] && in_array($k['tab'], $ctx->visibleTabs, true)) ? $tabUrl($k['tab'], $k['extra']) : null)
            @if($href)<a href="{{ $href }}" class="stat sp-kpi is-{{ $k['tone'] }}">@else<div class="stat sp-kpi is-{{ $k['tone'] }}">@endif
                <div class="n">{{ $k['value'] }}</div>
                <div class="l"><i class="fa-solid {{ $k['icon'] }}" aria-hidden="true"></i>{{ $k['label'] }}</div>
                @if($k['sub'])<div class="s">{{ $k['sub'] }}</div>@endif
            @if($href)</a>@else</div>@endif
        @endforeach
    </div>
@endif
