{{-- The session filter of a year-stamped care list (default: every session). --}}
@if($years)
    <x-form.select name="academic_year_id" :options="$years->mapWithKeys(fn ($y) => [$y->id => $y->title])->all()" :value="$yearId" :placeholder="__('p9.all_sessions')" />
@endif
