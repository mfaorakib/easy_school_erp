<x-form.section :title="__('p9.health_profile')" :description="__('p9.health_profile_hint')" />
<x-form.select name="blood_group" :label="__('p9.f_blood_group')" :options="array_combine(\Modules\AcademicCore\Models\StudentHealthProfile::BLOOD_GROUPS, \Modules\AcademicCore\Models\StudentHealthProfile::BLOOD_GROUPS)" col="4" />
<x-form.input name="doctor_name" :label="__('p9.f_doctor_name')" maxlength="120" col="4" />
<x-form.input name="doctor_phone" :label="__('p9.f_doctor_phone')" maxlength="20" inputmode="tel" col="4" />
<x-form.textarea name="allergies" :label="__('p9.f_allergies')" :hint="__('p9.list_hint')" maxlength="2000" rows="2" col="6" />
<x-form.textarea name="chronic_conditions" :label="__('p9.f_chronic_conditions')" :hint="__('p9.list_hint')" maxlength="2000" rows="2" col="6" />
<x-form.textarea name="current_medications" :label="__('p9.f_current_medications')" :hint="__('p9.list_hint')" maxlength="2000" rows="2" col="6" />
<x-form.textarea name="disabilities" :label="__('p9.f_disabilities')" :hint="__('p9.list_hint')" maxlength="2000" rows="2" col="6" />
<x-form.input name="insurance_provider" :label="__('p9.f_insurance_provider')" maxlength="120" col="6" />
<x-form.input name="insurance_policy_no" :label="__('p9.f_insurance_policy_no')" maxlength="60" col="6" />
<x-form.textarea name="notes" :label="__('ui.notes')" maxlength="2000" rows="3" />
