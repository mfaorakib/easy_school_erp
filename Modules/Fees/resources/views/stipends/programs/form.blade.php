@extends('layouts.admin')
@section('title', __('ui.stipend_programs'))

@section('content')
<x-ui.page-head :title="($program->exists ? __('ui.edit') : __('ui.add')).' — '.__('ui.stipend_programs')" :back="route('fees.stipends.programs.index')" />

<x-form :action="$program->exists ? route('fees.stipends.programs.update', $program) : route('fees.stipends.programs.store')"
        :method="$program->exists ? 'PUT' : 'POST'" :model="$program" :cancel="route('fees.stipends.programs.index')">
    <x-form.input name="name" :label="__('ui.name')" required maxlength="150" col="6" />
    <x-form.input name="code" :label="__('a4.code')" maxlength="40" col="6" />
    <x-form.select name="source" :label="__('ui.stipend_source')" required :blank="false" col="4"
                   :options="collect(\Modules\Fees\Models\StipendProgram::SOURCES)->mapWithKeys(fn ($s) => [$s => __('ui.stipend_source_'.$s)])->all()" />
    <x-form.input name="funder" :label="__('ui.stipend_funder')" maxlength="150" col="4" />
    <x-form.input name="default_amount" type="number" :label="__('ui.stipend_default_amount')" required step="0.01" min="0" max="9999999.99" col="4" />
    <x-form.textarea name="description" :label="__('ui.description')" maxlength="1000" />
    <x-form.checkbox name="is_active" :label="__('ui.active')" :checked="$program->is_active ?? true" />
</x-form>
@endsection
