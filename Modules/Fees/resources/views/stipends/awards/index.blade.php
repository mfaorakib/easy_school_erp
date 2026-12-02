@extends('layouts.admin')
@section('title', __('ui.stipend_awards'))

@section('content')
<x-ui.page-head :title="__('ui.stipend_awards')">
    <a href="{{ route('fees.stipends.programs.index') }}" class="btn btn-ghost"><i class="fa-solid fa-layer-group" aria-hidden="true"></i>{{ __('ui.stipend_programs') }}</a>
    <a href="{{ route('fees.stipends.report') }}" class="btn btn-ghost"><i class="fa-solid fa-chart-column" aria-hidden="true"></i>{{ __('ui.stipend_report') }}</a>
</x-ui.page-head>

@if($programs->isEmpty())
    <div class="card">
        <x-ui.empty :text="__('ui.no_records')" icon="fa-folder-open" />
        <p style="text-align:center"><a href="{{ route('fees.stipends.programs.create') }}" class="btn">{{ __('ui.stipend_programs') }}</a></p>
    </div>
@else

@can('stipends.manage')
    {{-- Award one student / a whole class (how a government stipend list is actually enrolled). --}}
    <details class="card" @if($errors->any()) open @endif>
        <summary style="cursor:pointer;font-weight:700"><i class="fa-solid fa-user-plus" aria-hidden="true"></i> {{ __('ui.stipend_award_one') }}</summary>
        <div style="margin-top:1rem">
            <x-form :card="false" :action="route('fees.stipends.awards.store')" :submit="__('ui.stipend_award_one')">
                <x-form.select name="stipend_program_id" :label="__('ui.stipend_programs')" :options="$programOptions" required col="6" />
                <x-form.field name="student_id" :label="__('ui.student')" required col="6">
                    <div data-picker="students" data-picker-name="student_id" data-picker-value="{{ old('student_id') }}"
                         data-picker-placeholder="{{ __('a4.student_picker_ph') }}"></div>
                </x-form.field>
                <x-form.input name="amount" type="number" :label="__('ui.stipend_instalment')" step="0.01" min="0" max="9999999.99"
                              :hint="__('a4.award_amount_hint')" col="4" />
                <x-form.input name="payee_name" :label="__('ui.stipend_payee')" maxlength="150" col="4" />
                <x-form.input name="payee_account" :label="__('a4.payee_account')" maxlength="60" col="4" />
            </x-form>
        </div>
    </details>

    <details class="card">
        <summary style="cursor:pointer;font-weight:700"><i class="fa-solid fa-users" aria-hidden="true"></i> {{ __('ui.stipend_award_class') }}</summary>
        <div style="margin-top:1rem">
            <x-form :card="false" :action="route('fees.stipends.awards.class')" :submit="__('ui.stipend_award_class')">
                <x-form.select name="stipend_program_id" :label="__('ui.stipend_programs')" :options="$programOptions" required :blank="false" col="4" />
                <x-form.select name="class_id" :label="__('ui.class')" :options="$classes" :placeholder="__('ui.all')" col="4" />
                <x-form.select name="section_id" :label="__('ui.section')" :options="$sections" :placeholder="__('ui.all')" col="4" />
            </x-form>
        </div>
    </details>
@endcan

<x-ui.table :paginator="$awards" :search="__('a4.awards_search_ph')" trash selectable
            :bulk="route('fees.stipends.awards.bulk')" bulk-can="stipends.manage" :empty="__('ui.stipend_no_awards')">
    <x-slot:filters>
        <x-form.select name="program_id" :options="$programOptions" :value="request('program_id')" :placeholder="__('ui.stipend_programs').': '.__('ui.all')" />
        <x-form.select name="class_id" :options="$classes" :value="request('class_id')" :placeholder="__('ui.class').': '.__('ui.all')" />
        <x-form.select name="status" :value="request('status')" :placeholder="__('ui.status').': '.__('ui.all')"
                       :options="['active' => __('ui.active'), 'suspended' => __('a4.st_suspended'), 'ended' => __('a4.st_ended')]" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.student') }}</th>
        <th>{{ __('ui.stipend_programs') }}</th>
        <th class="col-num">{{ __('ui.stipend_instalment') }}</th>
        <th class="col-num">{{ __('ui.stipend_paid_total') }}</th>
        <th>{{ __('ui.stipend_payee') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($awards as $a)
        <x-ui.tr :loop="$loop" :row="$a">
            <td><div class="ui-cell-title">{{ $a->student?->full_name ?? '—' }}</div><div class="ui-cell-sub">{{ __('ui.admission_no') }}: {{ $a->student?->admission_no ?? '—' }}</div></td>
            <td>{{ $a->program?->name ?? '—' }}<div class="ui-cell-sub">{{ $a->program ? __('ui.stipend_source_'.$a->program->source) : '—' }}</div></td>
            <td class="col-num">{{ number_format($a->instalmentAmount(), 2) }}</td>
            <td class="col-num"><strong>{{ number_format((float) $a->paid_sum, 2) }}</strong><div class="ui-cell-sub">{{ $a->paid_count }}×</div></td>
            <td>{{ $a->payee_name ?? '—' }}@if($a->payee_account)<div class="ui-cell-sub">{{ $a->payee_method }} {{ $a->payee_account }}</div>@endif</td>
            <td><x-ui.badge :status="$a->status" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('fees.stipends.awards.show', $a)" view-can="stipends.view"
                    :edit="route('fees.stipends.awards.edit', $a)" edit-can="stipends.manage"
                    :delete="route('fees.stipends.awards.destroy', $a)" delete-can="stipends.manage"
                    :restore="route('fees.stipends.awards.restore', $a->id)"
                    :force="route('fees.stipends.awards.force', $a->id)"
                    :trashed="$a->trashed()" :name="($a->student?->full_name ?? '').' — '.($a->program?->name ?? '')" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endif
@endsection
