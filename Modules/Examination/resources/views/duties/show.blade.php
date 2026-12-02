@extends('layouts.admin')
@section('title', __('p8.duty_log'))

@section('content')
<x-ui.page-head :title="($duty->teacher?->full_name ?? '—').' — '.$duty->duty_date?->format('d M Y')"
                :subtitle="$duty->exam?->name" :back="route('exam.duties.index')">
    <a href="{{ route('exam.duties.slip', ['teacher' => $duty->teacher_id, 'exam_id' => $duty->exam_id]) }}" class="btn btn-ghost" target="_blank"><i class="fa-solid fa-print" aria-hidden="true"></i>{{ __('p8.duty_slip') }}</a>
    @can('examination.edit')
        <a href="{{ route('exam.duties.edit', $duty) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
    @endcan
</x-ui.page-head>

@if($conflicts)
    <div class="card" role="alert" style="border-inline-start:4px solid #d97706;margin-bottom:1rem">
        <strong><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i> {{ __('p8.teacher_busy') }}</strong>
        <ul style="margin:.4rem 0 0;padding-inline-start:1.2rem">@foreach($conflicts as $c)<li>{{ $c['label'] }}</li>@endforeach</ul>
    </div>
@endif

<x-ui.detail>
    <div><dt>{{ __('ui.exam') }}</dt><dd>{{ $duty->exam?->name ?? '—' }}</dd></div>
    <div><dt>{{ __('ui.date') }}</dt><dd>{{ $duty->duty_date?->format('d M Y') }}</dd></div>
    <div><dt>{{ __('p8.time') }}</dt><dd>{{ $duty->timeLabel() }}@if($duty->shift) · {{ $duty->shift }}@endif</dd></div>
    <div><dt>{{ __('ui.room') }}</dt><dd>{{ $duty->classroom?->room_no ?: __('p8.no_room_post') }}</dd></div>
    <div><dt>{{ __('ui.staff') }}</dt><dd>{{ $duty->teacher?->full_name ?? '—' }}@if($duty->teacher?->designation) <span class="ui-cell-sub">{{ $duty->teacher->designation->title }}</span>@endif</dd></div>
    <div><dt>{{ __('ui.role') }}</dt><dd>{{ $roles[$duty->role] ?? $duty->role }}</dd></div>
    <div><dt>{{ __('ui.status') }}</dt><dd><x-ui.badge :status="$duty->status" :label="$statuses[$duty->status] ?? $duty->status" /></dd></div>
    <div><dt>{{ __('p8.attended_at') }}</dt><dd>{{ $duty->attended_at?->format('d M Y H:i') ?? '—' }}</dd></div>
    <div><dt>{{ __('p8.recorded_by') }}</dt><dd>{{ $duty->recorder?->name ?? '—' }}</dd></div>
    <div class="is-wide"><dt>{{ __('ui.notes') }}</dt><dd>{{ $duty->notes ?: '—' }}</dd></div>
</x-ui.detail>

@can('examination.edit')
    @unless($duty->trashed())
        <div class="card" style="margin-top:1rem">
            <h2 style="margin:0 0 .6rem;font-size:1rem">{{ __('p8.record_attendance') }}</h2>
            <div style="display:flex;flex-wrap:wrap;gap:.5rem">
                @foreach(['attended' => ['fa-user-check', 'btn-success'], 'absent' => ['fa-user-xmark', 'btn-ghost'], 'cancelled' => ['fa-ban', 'btn-ghost'], 'assigned' => ['fa-rotate-left', 'btn-ghost']] as $st => [$icon, $cls])
                    @if($duty->status !== $st)
                        <form method="POST" action="{{ route('exam.duties.mark', $duty) }}" @if(in_array($st, ['absent', 'cancelled'], true)) data-confirm="{{ __('p8.confirm_'.$st) }}" data-confirm-ok="{{ __('p8.mark_'.$st) }}" @endif>
                            @csrf
                            <input type="hidden" name="status" value="{{ $st }}">
                            <button type="submit" class="btn {{ $cls }}"><i class="fa-solid {{ $icon }}" aria-hidden="true"></i>{{ __('p8.mark_'.$st) }}</button>
                        </form>
                    @endif
                @endforeach
            </div>
        </div>
    @endunless
@endcan
@endsection
