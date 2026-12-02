@php($kinds = collect(\Modules\AcademicCore\Models\StudentMeeting::KINDS)->mapWithKeys(fn ($k) => [$k => __('p9.kind_'.$k)])->all())
<x-form.input type="date" name="meeting_on" :label="__('ui.date')" required min="1990-01-02" max="{{ now()->toDateString() }}" col="4" />
<x-form.select name="kind" :label="__('p9.f_kind')" :options="$kinds" :blank="false" required col="4" />
<x-form.input name="attendees" :label="__('p9.f_attendees')" maxlength="255" :hint="__('p9.f_attendees_hint')" col="4" />
<x-form.textarea name="summary" :label="__('p9.f_summary')" required maxlength="5000" rows="5" />
<x-form.textarea name="action_items" :label="__('p9.f_action_items')" maxlength="3000" rows="3" />
<x-form.input type="date" name="follow_up_on" :label="__('p9.f_follow_up_on')" min="1990-01-02" max="2099-12-31" :hint="__('p9.f_follow_up_hint')" col="6" />
@if($record->exists && $record->follow_up_on)
    <x-form.checkbox name="follow_up_done" :label="__('p9.follow_up_done')" col="6" />
@endif
@if(\Modules\AcademicCore\Support\CareAccess::confidential())
    <x-form.checkbox name="is_confidential" :label="__('p9.f_is_confidential')" :hint="__('p9.f_is_confidential_hint')" />
@endif
