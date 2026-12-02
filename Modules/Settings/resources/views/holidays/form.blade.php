@extends('layouts.admin')
@section('title', __('ui.holidays'))

@section('content')
<x-ui.page-head :title="($holiday->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.holidays')" :back="route('settings.holidays.index')" />

<x-form :action="$holiday->exists ? route('settings.holidays.update', $holiday) : route('settings.holidays.store')"
        :method="$holiday->exists ? 'PUT' : 'POST'" :model="$holiday" :cancel="route('settings.holidays.index')">
    <x-form.input name="title" :label="__('ui.name')" required maxlength="255" col="12" />
    <x-form.input type="date" name="from_date" :label="__('a10.from')" required min="2000-01-01" max="2100-12-31" col="6" />
    <x-form.input type="date" name="to_date" :label="__('a10.to')" required min="2000-01-01" max="2100-12-31" col="6"
                  :hint="__('a10.holiday_max_hint', ['max' => \Modules\Settings\Http\Controllers\HolidayController::MAX_DAYS])" />
    <x-form.input name="description" :label="__('ui.description')" maxlength="255" col="12" />
</x-form>
@endsection
