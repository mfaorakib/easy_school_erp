<x-form.input name="name" :label="__('ui.name')" required maxlength="120" col="6" />
<x-form.input name="relation" :label="__('p9.f_relation')" required maxlength="60" :hint="__('p9.relation_hint')" col="6" />
<x-form.input name="phone" :label="__('ui.mobile')" required maxlength="20" inputmode="tel" col="6" />
<x-form.input name="alt_phone" :label="__('p9.f_alt_phone')" maxlength="20" inputmode="tel" col="6" />
<x-form.input name="address" :label="__('p9.f_address')" maxlength="255" />
<x-form.checkbox name="is_emergency" :label="__('p9.f_is_emergency')" :hint="__('p9.f_is_emergency_hint')" col="6" />
<x-form.checkbox name="can_pickup" :label="__('p9.f_can_pickup')" :hint="__('p9.f_can_pickup_hint')" col="6" />
<x-form.input type="number" name="priority" :label="__('p9.f_priority')" required min="1" max="20" step="1" :hint="__('p9.f_priority_hint')" col="4" />
<x-form.input name="id_no" :label="__('p9.f_id_no')" maxlength="40" :hint="__('p9.f_id_no_hint')" col="8" />
<x-form.file name="photo" :label="__('p9.f_photo')" accept="image/png,image/jpeg,image/webp" :current="$record->photoUrl()" :hint="__('p9.f_photo_hint')" />
@if($record->exists && $record->photo)
    <x-form.checkbox name="remove_photo" :label="__('p9.remove_photo')" :checked="false" />
@endif
<x-form.textarea name="notes" :label="__('ui.notes')" maxlength="1000" rows="2" />
