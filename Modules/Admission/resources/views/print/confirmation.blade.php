@extends('documents::print.layout', ['title' => __('ui.admission_confirmation'), 'backUrl' => route('admission.admin.applications.show', $application)])

@section('print-styles')
    .slip{background:#fff;max-width:720px;margin:24px auto;padding:32px 38px;box-shadow:0 14px 36px -18px rgba(2,6,23,.35);
        border:1px solid #e5e7eb;border-top:6px solid #4f46e5}
    .slip .top{text-align:center;margin-bottom:18px;border-bottom:1px solid #e5e7eb;padding-bottom:14px}
    .slip .top h2{margin:0;font-size:1.4rem}
    .slip .top .sub{color:#64748b;font-size:.9rem;margin-top:.3rem}
    .slip .ref{text-align:center;margin-bottom:18px}
    .slip .ref b{font-size:1.3rem;letter-spacing:.03em}
    .slip .grid{display:grid;grid-template-columns:1fr 1fr;gap:.6rem 2rem;font-size:.92rem;margin-bottom:18px}
    .slip .grid div b{display:block;color:#64748b;font-size:.76rem;font-weight:600;text-transform:uppercase;letter-spacing:.03em}
    .slip .placement{background:linear-gradient(135deg,#4f46e5,#0ea5e9);color:#fff;border-radius:12px;padding:14px 18px;
        display:flex;justify-content:space-around;text-align:center;margin-bottom:24px}
    .slip .placement div b{display:block;font-size:1.15rem}
    .slip .placement div span{font-size:.78rem;opacity:.85}
    .slip .signs{display:flex;justify-content:space-between;margin-top:56px}
    .slip .signs .s{border-top:1.5px solid #475569;padding-top:5px;font-size:.8rem;color:#475569;min-width:160px;text-align:center}
@endsection

@section('documents')
<div class="slip">
    <div class="top">
        <h2>{{ \Modules\Builder\Models\SiteSetting::current()->site_name ?: config('app.name') }}</h2>
        <div class="sub">{{ __('ui.admission_confirmation') }}</div>
    </div>

    <div class="ref">
        <b>{{ $application->unique_id }}</b>
    </div>

    <div class="grid">
        <div><b>{{ __('ui.reference_no') }}</b>{{ $application->reference_no }}</div>
        <div><b>{{ __('ui.name') }}</b>{{ $application->fullName() }}</div>
        <div><b>Gender</b>{{ $application->gender->name ?? '—' }}</div>
        <div><b>Date of Birth</b>{{ optional($application->date_of_birth)->format('d M Y') ?? '—' }}</div>
        <div><b>{{ __('ui.guardian') }}</b>{{ $application->guardian_name ?? '—' }} ({{ $application->guardian_relation ?? '—' }})</div>
        <div><b>{{ __('ui.guardian') }} — Mobile</b>{{ $application->guardian_mobile ?? '—' }}</div>
        <div><b>{{ __('ui.present_address') }}</b>{{ $application->present_address ?? '—' }}</div>
        <div><b>{{ __('ui.previous_school') }}</b>{{ $application->previous_school ?? '—' }}</div>
    </div>

    <div class="placement">
        <div><b>{{ optional($record)->schoolClass->name ?? $application->desiredClass->name ?? '—' }}</b><span>{{ __('ui.class') }}</span></div>
        <div><b>{{ optional($record)->section->name ?? '—' }}</b><span>{{ __('ui.section') }}</span></div>
        <div><b>{{ optional($record)->roll_no ?? '—' }}</b><span>Roll</span></div>
    </div>

    <div class="grid">
        <div><b>{{ __('ui.reviewed_by') }}</b>{{ $application->reviewer->name ?? '—' }}</div>
        <div><b>{{ __('ui.reviewed_at') }}</b>{{ optional($application->reviewed_at)->format('d M Y, h:i A') }}</div>
    </div>

    <div class="signs">
        <div class="s">{{ __('ui.guardian') }}</div>
        <div class="s">{{ __('ui.reviewed_by') }}</div>
    </div>
</div>
@endsection
