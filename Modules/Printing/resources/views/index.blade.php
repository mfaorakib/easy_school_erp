@extends('layouts.admin')
@section('title', __('ui.print_center'))

@section('content')
@php
    // Every printable document, grouped by who/what it is about.
    // [route, icon, title, help text, permission (null = printing.use, already required for the hub)]
    $groups = [
        __('ph.group_exams') => [
            [route('printing.marksheet'), 'fa-file-lines', __('ui.marksheet'), __('a6.pc_marksheet'), null],
            [route('printing.tabulation'), 'fa-table', __('ui.tabulation'), __('a6.pc_tabulation'), null],
            [route('printing.progress'), 'fa-chart-line', __('ui.progress_card'), __('a6.pc_progress'), null],
            [route('printing.admit_card'), 'fa-id-badge', __('p1.admit_cards'), __('p1.pc_admit_card'), null],
            [route('printing.routine'), 'fa-calendar-days', __('ui.exam_routine'), __('a6.pc_routine'), null],
            [route('printing.seat_plan'), 'fa-chair', __('ui.seat_plan'), __('a6.pc_seat_plan'), null],
        ],
        __('ph.group_students') => [
            [route('printing.roster'), 'fa-list-ol', __('p2.roster_title'), __('p2.pc_roster'), null],
            [route('printing.attendance_sheet'), 'fa-clipboard-user', __('p2.attendance_title'), __('p2.pc_attendance'), null],
            [route('printing.class_routine'), 'fa-clock', __('p2.class_routine_title'), __('p2.pc_class_routine'), null],
            [route('documents.idCards.index'), 'fa-id-card', __('ui.id_cards'), __('a6.pc_id_cards'), 'documents.generate'],
            [route('documents.certificates.index'), 'fa-graduation-cap', __('ui.certificates'), __('a6.pc_certificates'), 'documents.generate'],
        ],
        __('ph.group_fees') => [
            [route('printing.invoice'), 'fa-receipt', __('ui.fee_statement'), __('a6.pc_invoice'), null],
            [route('printing.due_notices'), 'fa-bell', __('p2.due_notices_title'), __('p2.pc_due_notices'), null],
            [route('fees.payments.index'), 'fa-file-invoice-dollar', __('p3.hub_receipts_title'), __('p3.hub_receipts_desc'), 'fees.view'],
        ],
        __('ph.group_staff') => [
            [route('printing.teacher_routine'), 'fa-chalkboard-user', __('p2.teacher_routine_title'), __('p2.pc_teacher_routine'), null],
            [route('printing.staff_directory'), 'fa-address-book', __('p2.staff_directory_title'), __('p2.pc_staff_directory'), null],
            [route('payroll.payslips.index'), 'fa-money-check-dollar', __('p3.hub_payslips_title'), __('p3.hub_payslips_desc'), 'payroll.view'],
        ],
    ];
@endphp

<x-ui.page-head :title="__('ui.print_center')" />

<style>
    .pc-group{ margin:0 0 1.75rem; }
    .pc-group > h2{ margin:0 0 .75rem; font-size:.78rem; font-weight:700; letter-spacing:.08em; text-transform:uppercase; color:var(--muted); }
    .pc-grid{ display:grid; gap:1rem; grid-template-columns:repeat(auto-fill, minmax(min(100%, 15rem), 1fr)); }
    .pc-grid > .pc-tile{ margin:0; }   /* beats the shared ".card + .card" top margin, which pushed every tile but the first down */
    .pc-tile{ display:block; margin:0; padding:1.25rem; text-decoration:none; color:inherit; transition:transform .12s ease, box-shadow .12s ease, border-color .12s ease; }
    .pc-tile:hover, .pc-tile:focus-visible{ transform:translateY(-2px); box-shadow:var(--shadow-md); border-color:var(--primary); }
    .pc-icon{ display:inline-grid; place-items:center; width:3rem; height:3rem; border-radius:12px; background:var(--primary-soft); color:var(--primary); font-size:1.4rem; }
    .pc-tile h3{ margin:.8rem 0 .2rem; font-size:1rem; }
    .pc-tile p{ margin:0; color:var(--muted); font-size:.85rem; }
</style>

@foreach($groups as $heading => $tools)
    @php $visible = array_values(array_filter($tools, fn ($t) => $t[4] === null || auth()->user()?->can($t[4]))); @endphp
    @if($visible)
        <section class="pc-group">
            <h2>{{ $heading }}</h2>
            <div class="pc-grid">
                @foreach($visible as [$href, $icon, $title, $help])
                    <a class="card pc-tile" href="{{ $href }}">
                        <span class="pc-icon"><i class="fa-solid {{ $icon }}" aria-hidden="true"></i></span>
                        <h3>{{ $title }}</h3>
                        <p>{{ $help }}</p>
                    </a>
                @endforeach
            </div>
        </section>
    @endif
@endforeach
@endsection
