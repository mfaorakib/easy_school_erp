@php($M = \Modules\AcademicCore\Models\StudentMeasurement::class)
<x-form.input type="date" name="measured_on" :label="__('p9.f_measured_on')" required min="{{ $student->date_of_birth?->toDateString() ?? '1990-01-02' }}" max="{{ now()->toDateString() }}" col="4" />
<x-form.input type="number" name="height_cm" :label="__('p9.f_height_cm')" min="{{ $M::MIN_HEIGHT }}" max="{{ $M::MAX_HEIGHT }}" step="0.1" suffix="cm" col="4" />
<x-form.input type="number" name="weight_kg" :label="__('p9.f_weight_kg')" min="{{ $M::MIN_WEIGHT }}" max="{{ $M::MAX_WEIGHT }}" step="0.1" suffix="kg" col="4" />
<p class="es-hint col-12" style="grid-column:1/-1;margin:0">{{ __('p9.bmi_auto_hint') }}</p>
<x-form.textarea name="notes" :label="__('ui.notes')" maxlength="1000" rows="2" />
