<x-form.input type="date" name="visited_on" :label="__('ui.date')" required min="1990-01-02" max="{{ now()->toDateString() }}" col="4" />
<x-form.input type="time" name="visit_time" :label="__('p9.f_time')" col="4" />
<x-form.input name="complaint" :label="__('p9.f_complaint')" required maxlength="255" col="12" />
<x-form.textarea name="action_taken" :label="__('p9.f_action_taken')" maxlength="2000" rows="3" />
<x-form.checkbox name="sent_home" :label="__('p9.f_sent_home')" col="6" />
<x-form.checkbox name="guardian_informed" :label="__('p9.f_guardian_informed')" col="6" />
