@extends('layouts.admin')
@section('title', __('ui.dashboard'))

@push('scripts')
    <script>
        window.EasySchool = window.EasySchool || {};
        window.EasySchool.dashboardWidgetUrl = @json(route('dashboard.widget'));
    </script>
    @vite(['resources/js/dashboard-charts.js'])
@endpush

@section('content')
<style>
    .dash-hello{display:flex;align-items:center;justify-content:space-between;gap:1rem;flex-wrap:wrap;
        background:linear-gradient(135deg,var(--primary),#0ea5e9);color:#fff;border-radius:16px;padding:1.3rem 1.5rem;margin-bottom:1.1rem;
        box-shadow:0 14px 30px -14px rgba(79,70,229,.5)}
    .dash-hello h1{margin:0;font-size:1.4rem}
    .dash-hello p{margin:.2rem 0 0;opacity:.9;font-size:.9rem}
    .dash-hello .quick{display:flex;gap:.5rem;flex-wrap:wrap}
    .qbtn{background:rgba(255,255,255,.16);color:#fff;border:1px solid rgba(255,255,255,.28);border-radius:10px;
        padding:.5rem .85rem;font-size:.85rem;font-weight:600;text-decoration:none;transition:background .15s}
    .qbtn:hover{background:rgba(255,255,255,.28)}

    /* Tiles are permission-gated, so the row flows with however many are shown. */
    .kpi-row{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:1rem;margin-bottom:1.1rem}
    @media(max-width:620px){.kpi-row{grid-template-columns:repeat(2,1fr)}}
    .kpi{position:relative;overflow:hidden;background:var(--surface);border:1px solid var(--border);border-radius:14px;padding:1.1rem 1.2rem;
        box-shadow:0 8px 22px -16px rgba(2,6,23,.5)}
    .kpi .ic{width:42px;height:42px;border-radius:11px;display:grid;place-items:center;font-size:1.3rem;margin-bottom:.6rem}
    .kpi .n{font-size:1.7rem;font-weight:800;line-height:1;letter-spacing:-.02em}
    .kpi .l{font-size:.78rem;color:var(--muted);margin-top:.25rem}

    .dash-grid{display:grid;gap:1rem;margin-bottom:1rem}
    .dash-11{grid-template-columns:1fr 1fr}
    @media(max-width:900px){.dash-11{grid-template-columns:1fr}}
    /* The chart widgets flow in one grid: each is permission-gated, so a hidden one must not leave a gap. */
    .dash-auto{grid-template-columns:repeat(auto-fit,minmax(min(100%,360px),1fr));align-items:start}
    @media(min-width:1100px){.dash-auto .widget.is-wide{grid-column:span 2}}
    .dash-auto .widget{min-width:0}
    .widget{background:var(--surface);border:1px solid var(--border);border-radius:14px;padding:1.15rem 1.25rem}
    .widget-title{display:flex;align-items:center;justify-content:space-between;margin:0 0 .85rem;font-size:1rem}
    .widget-title a{font-size:.78rem;color:var(--primary);text-decoration:none;font-weight:600}
    .mini{display:grid;grid-template-columns:repeat(3,1fr);gap:.6rem;margin-top:.8rem}
    .mini .box{background:var(--surface-2);border:1px solid var(--border);border-radius:10px;padding:.6rem .7rem;text-align:center}
    .mini .box b{display:block;font-size:1.15rem}
    .mini .box small{color:var(--muted);font-size:.72rem}
    /* --- Chart.js widget chrome (canvas sizing, period toggle) --- */
    .chart-canvas-wrap{position:relative;height:220px}
    .donut-canvas-wrap{position:relative;width:150px;height:150px;margin:0 auto}
    .donut-canvas-inner{position:absolute;inset:0;display:grid;place-items:center;text-align:center;pointer-events:none}
    .donut-canvas-inner b{font-size:1.4rem;display:block}
    .donut-canvas-inner small{color:var(--muted);font-size:.7rem}

    .period-toggle{display:inline-flex;background:var(--surface-2);border:1px solid var(--border);border-radius:8px;padding:2px}
    .period-toggle button{background:none;border:0;padding:.28rem .6rem;font-size:.72rem;font-weight:600;color:var(--muted);
        cursor:pointer;border-radius:6px;font-family:inherit;transition:background .15s,color .15s}
    .period-toggle button:hover{color:var(--text)}
    .period-toggle button.active{background:var(--primary);color:#fff}
    .period-toggle button:focus-visible{outline:2px solid var(--primary);outline-offset:1px}

    .mini.mini-4{grid-template-columns:repeat(4,1fr)}
    @media(max-width:480px){.mini.mini-4{grid-template-columns:repeat(2,1fr)}}
    .feed{list-style:none;margin:0;padding:0}
    .feed li{display:flex;gap:.7rem;padding:.55rem 0;border-bottom:1px solid var(--border);font-size:.88rem}
    .feed li:last-child{border-bottom:0}
    .feed li .t{color:var(--muted);font-size:.72rem;margin-inline-start:auto;white-space:nowrap}
    .todo-list{list-style:none;margin:.4rem 0 0;padding:0}
    .todo-list li{display:flex;align-items:center;gap:.55rem;padding:.4rem 0;border-bottom:1px solid var(--border)}
    .todo-list li:last-child{border-bottom:0}
    .todo-list li.done .es-check span{text-decoration:line-through;color:var(--muted)}
    .todo-list li form{display:inline;margin:0}
    .todo-list li form.todo-toggle{flex:1;min-width:0}
    .todo-list .es-field{margin:0}
    .todo-add{display:flex;gap:.5rem;align-items:flex-start}
    .todo-add .es-field{flex:1;min-width:0;margin:0}
    .dash-empty{color:var(--muted);font-size:.85rem;padding:.6rem 0}

    /* Phones: every control is at least 44px to tap (QA M-12). */
    @media(max-width:900px){
        .dash-hello{padding:1rem}
        .qbtn{min-height:44px;display:inline-flex;align-items:center}
        .period-toggle button{min-height:44px;padding:0 .9rem;font-size:.8rem}
        .widget-title{gap:.5rem}
        .widget-title a{display:inline-flex;align-items:center;min-height:44px;padding:0 .35rem}
        .feed li a{display:inline-flex;align-items:center;min-height:44px}
        .todo-list li{min-height:44px}
        .todo-add .btn{min-width:44px;justify-content:center}
    }
</style>

@php $hour = (int) now()->format('G'); $greet = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening'); @endphp
<div class="dash-hello">
    <div>
        <h1>{{ $greet }}, {{ auth()->user()->name }} <i class="fa-solid fa-hand" aria-hidden="true"></i></h1>
        <p>{{ now()->format('l, d F Y') }} · {{ optional(\Modules\Foundation\Models\AcademicYear::current())->title }}</p>
    </div>
    @include('dashboard::partials.quick')
</div>

{{-- The user's pinned pages as one-tap chips (filled by the pins script; hidden when nothing is pinned). --}}
<div class="pin-strip" data-pin-strip="chips" hidden></div>

@include('partials.push-prompt')

@include('dashboard::partials.onboarding')

@include('dashboard::partials.kpis')

<div id="dashboardCharts">
    {{-- Every widget below is shown only to someone who may open the page it summarises (QA M-13).
         A teacher-only user additionally gets figures for their own classes, never school-wide ones. --}}
    <div class="dash-grid dash-auto">
        @if($see['finance'])
            @include('dashboard::partials.finance')
        @endif
        @if($see['attendance'])
            @include('dashboard::partials.attendance')
        @endif
        @if($see['students'])
            @include('dashboard::partials.students-by-class')
        @endif
        @if($see['attendance'])
            @include('dashboard::partials.attendance-trend')
        @endif
        @if($see['fees'])
            @include('dashboard::partials.fee-trend')
        @endif
        @if($see['staffAttendance'])
            @include('dashboard::partials.staff-attendance')
        @endif
        @if($see['exams'])
            @include('dashboard::partials.exam-results')
        @endif
        @if($see['fees'])
            @include('dashboard::partials.fee-due')
        @endif
    </div>
</div>

<div class="dash-grid dash-11">
    @include('dashboard::partials.notices')
    @include('dashboard::partials.events')
</div>

<div class="dash-grid dash-11">
    @include('dashboard::partials.activity')
    @include('dashboard::partials.todos')
</div>
@endsection
