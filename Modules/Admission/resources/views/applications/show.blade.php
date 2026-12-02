@extends('layouts.admin')
@section('title', __('ui.admission_applications'))

@section('content')
@php
    $pending = $application->status === \Modules\Admission\Models\AdmissionApplication::STATUS_PENDING;
    $tone = ['pending' => 'warning', 'confirmed' => 'success', 'rejected' => 'danger'][$application->status] ?? 'muted';
@endphp

<x-ui.page-head :title="$application->fullName()" :subtitle="$application->reference_no" :back="route('admission.admin.applications.index')">
    <x-ui.badge :tone="$tone" :label="__('ui.'.$application->status)" />
    @if($pending)
        @can('admission.confirm')
            <a href="{{ route('admission.admin.applications.edit', $application) }}" class="btn btn-ghost"><i class="fa-solid fa-pen" aria-hidden="true"></i>{{ __('ui.edit') }}</a>
        @endcan
    @endif
    @can('admission.reject')
        <form method="POST" action="{{ route('admission.admin.applications.destroy', $application) }}" style="display:inline"
              data-confirm="{{ __('kit.confirm_delete', ['name' => '“'.$application->fullName().'”']) }}" data-confirm-ok="{{ __('ui.delete') }}">
            @csrf @method('DELETE')
            <button type="submit" class="btn btn-danger"><i class="fa-solid fa-trash" aria-hidden="true"></i>{{ __('ui.delete') }}</button>
        </form>
    @endcan
</x-ui.page-head>

<x-ui.detail>
    <div><dt>{{ __('ui.reference_no') }}</dt><dd><code>{{ $application->reference_no }}</code></dd></div>
    <div><dt>{{ __('ui.name') }}</dt><dd>{{ $application->fullName() }}</dd></div>
    <div><dt>{{ __('ui.desired_class') }}</dt><dd>{{ $application->desiredClass?->name ?? '—' }}</dd></div>
    <div><dt>{{ __('ui.desired_section') }}</dt><dd>{{ $application->desiredSection?->name ?? '—' }}</dd></div>
    <div><dt>{{ __('a1.gender') }}</dt><dd>{{ $application->gender?->name ?? '—' }}</dd></div>
    <div><dt>{{ __('a1.date_of_birth') }}</dt><dd>{{ optional($application->date_of_birth)->format('d M Y') ?? '—' }}</dd></div>
    <div><dt>{{ __('a1.religion') }}</dt><dd>{{ $application->religion?->name ?? '—' }}</dd></div>
    <div><dt>{{ __('a1.blood_group') }}</dt><dd>{{ $application->bloodGroup?->name ?? '—' }}</dd></div>
    <div><dt>{{ __('a1.birth_registration_no') }}</dt><dd>{{ $application->birth_registration_no ?: '—' }}</dd></div>
    <div><dt>{{ __('ui.previous_school') }}</dt><dd>{{ $application->previous_school ?: '—' }}</dd></div>
    <div><dt>{{ __('ui.guardian') }} — {{ __('ui.name') }}</dt><dd>{{ $application->guardian_name ?: '—' }}</dd></div>
    <div><dt>{{ __('ui.guardian') }} — {{ __('a1.relation') }}</dt><dd>{{ $application->guardian_relation ?: '—' }}</dd></div>
    <div><dt>{{ __('ui.guardian') }} — {{ __('ui.mobile') }}</dt><dd>{{ $application->guardian_mobile ?: '—' }}</dd></div>
    <div><dt>{{ __('ui.guardian') }} — {{ __('ui.email') }}</dt><dd>{{ $application->guardian_email ?: '—' }}</dd></div>
    <div class="is-wide"><dt>{{ __('ui.present_address') }}</dt><dd>{{ $application->present_address ?: '—' }}</dd></div>
    @if($application->photo_path)
        <div><dt>{{ __('ui.photo') }}</dt><dd><img src="{{ \Modules\Builder\Services\BuilderService::media($application->photo_path) }}" alt="" style="width:120px;height:120px;object-fit:cover;border-radius:12px"></dd></div>
    @endif
</x-ui.detail>

{{-- Uploaded documents (a child list of this application: view only) --}}
<x-ui.table :paginator="$documents" :title="__('ui.student_documents')" :per-page="false" :empty="__('ui.no_documents_yet')">
    <x-slot:head>
        <th>{{ __('ui.type') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>
    @foreach($documents as $doc)
        <x-ui.tr :loop="$loop">
            <td><div class="ui-cell-title">{{ $doc->type?->name ?? __('ui.student_documents') }}</div></td>
            <td class="ui-actions-cell"><x-ui.row-actions :view="$doc->url()" /></td>
        </x-ui.tr>
    @endforeach
</x-ui.table>

@if($pending)
    @can('admission.confirm')
    {{-- Confirm creates the student, a login and (usually) a parent login: say so while it works. --}}
    <x-form :action="route('admission.admin.applications.confirm', $application)" :files="true" :submit="__('ui.confirm')" id="confirm-application">
        <x-form.section :title="__('ui.confirm')" :description="__('a1.confirm_hint')" />
        <x-form.select name="class_id" :label="__('ui.class')" :options="$classes->pluck('name', 'id')->all()" :value="$application->desired_class_id" :blank="false" col="4" />
        <x-form.select name="section_id" :label="__('ui.section')" :options="$sections->pluck('name', 'id')->all()" :value="$application->desired_section_id" required col="4" />
        <x-form.file name="photo" :label="__('ui.photo')" accept="image/*" :hint="__('a1.confirm_photo_hint')" col="4" />
        <x-slot:actions>
            <span class="ui-cell-sub" id="confirm-progress" role="status" aria-live="polite" hidden><i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i> {{ __('a1.confirm_working') }}</span>
        </x-slot:actions>
    </x-form>
    <script>
        (function () {
            var form = document.getElementById('confirm-application');
            if (!form || form.dataset.progressBound) return;
            form.dataset.progressBound = '1';
            form.addEventListener('submit', function (e) {
                if (form.dataset.busy) { e.preventDefault(); return; }
                form.dataset.busy = '1';
                var note = document.getElementById('confirm-progress');
                if (note) note.hidden = false;
            });
        })();
    </script>
    @endcan

    @can('admission.reject')
    <x-form :action="route('admission.admin.applications.reject', $application)" :submit="__('ui.reject')" :confirm="__('ui.reject').'?'">
        <x-form.section :title="__('ui.reject')" />
        <x-form.textarea name="reason" :label="__('ui.rejection_reason')" required rows="3" maxlength="500" />
    </x-form>
    @endcan
@elseif($application->status === 'confirmed')
    <x-ui.detail>
        <div><dt>{{ __('ui.unique_id') }}</dt><dd><strong style="font-size:1.25rem">{{ $application->unique_id }}</strong></dd></div>
        <div><dt>{{ __('a1.enrolled_student') }}</dt><dd>
            @if($application->student)
                @can('students.view')<a href="{{ route('academic.students.show', $application->student) }}">{{ $application->student->full_name }}</a>@else{{ $application->student->full_name }}@endcan
            @else — @endif
        </dd></div>
        <div><dt>{{ __('ui.reviewed_by') }}</dt><dd>{{ $application->reviewer?->name ?? '—' }}</dd></div>
        <div><dt>{{ __('ui.reviewed_at') }}</dt><dd>{{ optional($application->reviewed_at)->format('d M Y, h:i A') }}</dd></div>
    </x-ui.detail>
    <p><a href="{{ route('admission.admin.applications.print', $application) }}" target="_blank" class="btn"><i class="fa-solid fa-print" aria-hidden="true"></i>{{ __('ui.print') }}</a></p>
@else
    <x-ui.detail>
        <div class="is-wide"><dt>{{ __('ui.rejection_reason') }}</dt><dd>{{ $application->rejection_reason }}</dd></div>
        <div><dt>{{ __('ui.reviewed_by') }}</dt><dd>{{ $application->reviewer?->name ?? '—' }}</dd></div>
        <div><dt>{{ __('ui.reviewed_at') }}</dt><dd>{{ optional($application->reviewed_at)->format('d M Y, h:i A') }}</dd></div>
    </x-ui.detail>
@endif
@endsection
