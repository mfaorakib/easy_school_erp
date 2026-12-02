@if(empty($contacts))
    <div class="es-field col-12"><p class="es-hint" style="margin:0"><i class="fa-solid fa-circle-info" aria-hidden="true"></i> {{ __('p9.no_authorised_persons') }}</p></div>
@endif
<x-form.input type="datetime-local" name="picked_up_at" :label="__('p9.f_picked_up_at')" required min="1990-01-02T00:00" max="{{ now()->format('Y-m-d\TH:i') }}" col="6" />
<x-form.select name="student_contact_id" :label="__('p9.f_picked_up_by_contact')" :options="$contacts" :placeholder="__('p9.someone_else')" col="6" />
<x-form.input name="picked_up_by" :label="__('p9.f_picked_up_by')" maxlength="120" :hint="__('p9.picked_up_by_hint')" />
<x-form.input name="reason" :label="__('p9.f_reason')" required maxlength="255" />
<x-form.textarea name="notes" :label="__('ui.notes')" maxlength="1000" rows="2" />
