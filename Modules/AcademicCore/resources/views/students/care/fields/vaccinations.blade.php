<x-form.input name="vaccine" :label="__('p9.f_vaccine')" required maxlength="120" col="6" />
<x-form.input type="number" name="dose_no" :label="__('p9.f_dose_no')" min="1" max="20" step="1" col="6" />
<x-form.input type="date" name="given_on" :label="__('p9.f_given_on')" required min="{{ $student->date_of_birth?->toDateString() ?? '1990-01-02' }}" max="{{ now()->toDateString() }}" col="6" />
<x-form.input type="date" name="next_due_on" :label="__('p9.f_next_due_on')" min="1990-01-02" max="2099-12-31" col="6" />
<x-form.textarea name="notes" :label="__('ui.notes')" maxlength="1000" rows="2" />
