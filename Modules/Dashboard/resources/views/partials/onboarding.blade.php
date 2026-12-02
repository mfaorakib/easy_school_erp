{{-- Set-up checklist: a step is offered only to someone who may actually perform it (it was a 403 otherwise). --}}
@php
    $__u = auth()->user();
    $__steps = collect([
        ['perm' => 'academic.create', 'done' => $kpis['classes'] > 0, 'label' => __('ui.onboarding_step_class'), 'url' => route('academic.classes.create')],
        ['perm' => 'academic.create', 'done' => \Modules\AcademicCore\Models\Section::count() > 0, 'label' => __('ui.onboarding_step_section'), 'url' => route('academic.sections.create')],
        ['perm' => 'academic.create', 'done' => \Modules\AcademicCore\Models\Subject::count() > 0, 'label' => __('ui.onboarding_step_subject'), 'url' => route('academic.subjects.create')],
        ['perm' => 'students.create', 'done' => $kpis['students'] > 0, 'label' => __('ui.onboarding_step_student'), 'url' => route('academic.students.create')],
    ])->filter(fn ($st) => $__u && $__u->can($st['perm']))->values()->all();
    $__doneCount = collect($__steps)->where('done', true)->count();
@endphp
@if(count($__steps) > 0 && $__doneCount < count($__steps))
<div class="card onboarding-card" style="margin-bottom:1.1rem">
    <div class="widget-title">
        <span><i class="fa-solid fa-rocket" aria-hidden="true" style="color:var(--primary);margin-inline-end:.4rem"></i>{{ __('ui.onboarding_title') }}</span>
        <span class="badge">{{ $__doneCount }}/{{ count($__steps) }}</span>
    </div>
    <p class="l" style="color:var(--muted);margin:0 0 .9rem">{{ __('ui.onboarding_subtitle') }}</p>
    <div class="onboarding-steps">
        @foreach($__steps as $step)
            <a href="{{ $step['url'] }}" class="onboarding-step {{ $step['done'] ? 'is-done' : '' }}">
                <span class="onboarding-step-check"><i class="fa-solid {{ $step['done'] ? 'fa-check' : 'fa-arrow-right' }}" aria-hidden="true"></i></span>
                <span>{{ $step['label'] }}</span>
            </a>
        @endforeach
    </div>
</div>
<style>
    .onboarding-steps{display:flex;flex-wrap:wrap;gap:.6rem}
    .onboarding-step{display:flex;align-items:center;gap:.55rem;background:var(--surface-2);border:1px solid var(--border);
        border-radius:10px;padding:.55rem .9rem;font-size:.85rem;font-weight:600;color:var(--text);transition:border-color .15s,background .15s}
    .onboarding-step:hover{border-color:var(--primary);background:var(--primary-soft)}
    .onboarding-step-check{width:20px;height:20px;border-radius:50%;flex-shrink:0;display:inline-flex;align-items:center;justify-content:center;
        background:var(--surface);border:1px solid var(--border);font-size:.65rem;color:var(--muted)}
    .onboarding-step.is-done{opacity:.65}
    .onboarding-step.is-done .onboarding-step-check{background:var(--success);border-color:var(--success);color:#fff}
    .onboarding-step.is-done span:last-child{text-decoration:line-through}
</style>
@endif
