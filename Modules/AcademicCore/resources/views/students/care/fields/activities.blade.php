@php($kinds = collect(\Modules\AcademicCore\Models\StudentActivity::KINDS)->mapWithKeys(fn ($k) => [$k => __('p9.akind_'.$k)])->all())
@php($levels = collect(\Modules\AcademicCore\Models\StudentActivity::LEVELS)->mapWithKeys(fn ($k) => [$k => __('p9.level_'.$k)])->all())
<x-form.select name="kind" :label="__('p9.f_kind')" :options="$kinds" :blank="false" required col="4" />
<x-form.input name="title" :label="__('p9.f_title')" required maxlength="150" :hint="__('p9.f_title_hint')" col="8" />
<x-form.select name="level" :label="__('p9.f_level')" :options="$levels" :placeholder="__('p9.no_level')" col="4" />
<x-form.input name="position" :label="__('p9.f_position')" maxlength="100" :hint="__('p9.f_position_hint')" col="8" />
<x-form.input type="date" name="activity_date" :label="__('p9.f_activity_date')" required min="{{ $student->date_of_birth?->toDateString() ?? '1990-01-02' }}" max="{{ now()->toDateString() }}" col="4" />
<x-form.input type="date" name="end_date" :label="__('p9.f_end_date')" min="1990-01-02" max="2099-12-31" :hint="__('p9.f_end_date_hint')" col="4" />
<x-form.input name="organiser" :label="__('p9.f_organiser')" maxlength="150" col="4" />
@if(! empty($certificates) || $record->certificate_log_id)
    <x-form.select name="certificate_log_id" :label="__('p9.certificate')" :options="$certificates" :placeholder="__('p9.no_certificate')" :hint="__('p9.certificate_hint')" />
@endif
<x-form.textarea name="notes" :label="__('ui.notes')" maxlength="2000" rows="3" />
