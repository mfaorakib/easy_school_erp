@extends('builder::public.layout')

@section('body')
<style>
    .apply-form .field label{display:block;font-weight:600;font-size:.9rem;margin-bottom:.35rem}
    .apply-form .field input,
    .apply-form .field select,
    .apply-form .field textarea{width:100%;border:1px solid var(--line);border-radius:12px;padding:.7rem .9rem;font:inherit;background:#fff}
    .apply-form .field input:focus,
    .apply-form .field select:focus,
    .apply-form .field textarea:focus{outline:none;border-color:var(--primary)}
    .apply-form .field small{display:block;color:var(--muted);margin-top:.35rem;font-size:.82rem}
    .apply-form .grid-2{display:grid;grid-template-columns:1fr 1fr;gap:1rem}
    .apply-form .full{grid-column:1/-1}
    .apply-form .submit-row{grid-column:1/-1;text-align:center;margin-top:.5rem}
    .form-errors{background:#fef2f2;border:1px solid #fecaca;color:#b91c1c;padding:.9rem 1.1rem;border-radius:12px;margin-bottom:1.5rem}
    .form-errors p{margin:.2rem 0}
    @media(max-width:700px){
        .apply-form .grid-2{grid-template-columns:1fr}
    }
</style>

<section>
    <div class="wrap narrow">
        <div class="sec-head">
            <span class="eyebrow">{{ __('a1.pub_admissions') }}</span>
            <h2>{{ __('a1.pub_apply_title') }}</h2>
            <p>{{ __('a1.pub_apply_intro') }}</p>
        </div>

        @if($errors->any())
            <div class="form-errors">
                @foreach($errors->all() as $e)
                    <p>{{ $e }}</p>
                @endforeach
            </div>
        @endif

        <div class="card">
            <form class="apply-form" method="POST" action="{{ route('admission.apply.store') }}" enctype="multipart/form-data">
                @csrf
                <div class="grid-2">
                    <div class="field">
                        <label for="first_name">{{ __('a1.first_name') }} *</label>
                        <input type="text" id="first_name" name="first_name" value="{{ old('first_name') }}" required>
                    </div>
                    <div class="field">
                        <label for="last_name">{{ __('a1.last_name') }}</label>
                        <input type="text" id="last_name" name="last_name" value="{{ old('last_name') }}">
                    </div>

                    <div class="field">
                        <label for="gender_id">{{ __('a1.gender') }}</label>
                        <select id="gender_id" name="gender_id">
                            <option value="">—</option>
                            @foreach($genders as $id => $name)
                                <option value="{{ $id }}" @selected(old('gender_id') == $id)>{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field">
                        <label for="date_of_birth">{{ __('a1.date_of_birth') }}</label>
                        <input type="date" id="date_of_birth" name="date_of_birth" value="{{ old('date_of_birth') }}"
                               min="{{ now()->subYears(\Modules\AcademicCore\Rules\RealisticBirthDate::MAX_AGE)->toDateString() }}"
                               max="{{ now()->subYears(\Modules\AcademicCore\Rules\RealisticBirthDate::MIN_AGE)->toDateString() }}">
                    </div>

                    <div class="field">
                        <label for="religion_id">{{ __('a1.religion') }}</label>
                        <select id="religion_id" name="religion_id">
                            <option value="">—</option>
                            @foreach($religions as $id => $name)
                                <option value="{{ $id }}" @selected(old('religion_id') == $id)>{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field">
                        <label for="blood_group_id">{{ __('a1.blood_group') }}</label>
                        <select id="blood_group_id" name="blood_group_id">
                            <option value="">—</option>
                            @foreach($bloodGroups as $id => $name)
                                <option value="{{ $id }}" @selected(old('blood_group_id') == $id)>{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="field full">
                        <label for="birth_registration_no">{{ __('a1.birth_registration_no') }}</label>
                        <input type="text" id="birth_registration_no" name="birth_registration_no" maxlength="30" value="{{ old('birth_registration_no') }}">
                    </div>

                    <div class="field">
                        <label for="desired_class_id">{{ __('ui.desired_class') }} *</label>
                        <select id="desired_class_id" name="desired_class_id" required>
                            <option value="">{{ __('a1.pub_select_class') }}</option>
                            @foreach($classes as $class)
                                <option value="{{ $class->id }}" @selected(old('desired_class_id') == $class->id)>{{ $class->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field">
                        <label for="desired_section_id">{{ __('a1.pub_preferred_section') }}</label>
                        <select id="desired_section_id" name="desired_section_id">
                            <option value="">{{ __('a1.pub_no_preference') }}</option>
                        </select>
                        <small>{{ __('a1.pub_section_hint') }}</small>
                    </div>

                    <div class="field">
                        <label for="guardian_name">{{ __('a1.guardian_name') }}</label>
                        <input type="text" id="guardian_name" name="guardian_name" value="{{ old('guardian_name') }}">
                    </div>
                    <div class="field">
                        <label for="guardian_relation">{{ __('a1.relation') }}</label>
                        <input type="text" id="guardian_relation" name="guardian_relation" value="{{ old('guardian_relation') }}" placeholder="{{ __('a1.pub_relation_ph') }}">
                    </div>

                    <div class="field">
                        <label for="guardian_mobile">{{ __('a1.guardian_mobile') }}</label>
                        <input type="text" id="guardian_mobile" name="guardian_mobile" value="{{ old('guardian_mobile') }}">
                    </div>
                    <div class="field">
                        <label for="guardian_email">{{ __('a1.guardian_email') }}</label>
                        <input type="email" id="guardian_email" name="guardian_email" value="{{ old('guardian_email') }}">
                    </div>

                    <div class="field full">
                        <label for="present_address">{{ __('ui.present_address') }}</label>
                        <textarea id="present_address" name="present_address" rows="3">{{ old('present_address') }}</textarea>
                    </div>

                    <div class="field full">
                        <label for="previous_school">{{ __('ui.previous_school') }}</label>
                        <input type="text" id="previous_school" name="previous_school" value="{{ old('previous_school') }}">
                    </div>

                    <div class="field full">
                        <label for="photo">{{ __('ui.photo') }}</label>
                        <input type="file" id="photo" name="photo" accept="image/*">
                        <small>{{ __('a1.pub_photo_hint') }}</small>
                    </div>

                    @foreach($documentTypes as $type)
                        <div class="field full">
                            <label for="doc_{{ $type->id }}">{{ $type->name }}{{ $type->is_required ? ' *' : '' }}</label>
                            <input type="file" id="doc_{{ $type->id }}" name="documents[{{ $type->id }}]" accept="image/*,.pdf" {{ $type->is_required ? 'required' : '' }}>
                            <small>{{ $type->is_required ? __('ui.required') : __('ui.optional') }} — {{ __('a1.pub_doc_hint') }}</small>
                        </div>
                    @endforeach

                    <div class="submit-row">
                        <button type="submit" class="btn btn-primary">{{ __('a1.pub_submit') }}</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</section>

<script>
(function () {
    var sectionsByClass = @json($sectionsByClass);
    var oldSectionId = '{{ old('desired_section_id') }}';
    var noPreference = @json(__('a1.pub_no_preference'));
    var classSelect = document.getElementById('desired_class_id');
    var sectionSelect = document.getElementById('desired_section_id');

    function renderSections() {
        var sections = sectionsByClass[classSelect.value] || [];
        sectionSelect.innerHTML = '';
        var none = document.createElement('option');
        none.value = '';
        none.textContent = noPreference;
        sectionSelect.appendChild(none);
        sections.forEach(function (section) {
            var opt = document.createElement('option');
            opt.value = section.id;
            opt.textContent = section.name;
            if (String(section.id) === oldSectionId) {
                opt.selected = true;
            }
            sectionSelect.appendChild(opt);
        });
    }

    classSelect.addEventListener('change', renderSections);
    renderSections();
})();
</script>
@endsection
