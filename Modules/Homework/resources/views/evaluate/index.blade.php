@extends('layouts.admin')
@section('title', __('ui.homework_evaluation'))

@section('content')
<x-ui.page-head :title="__('ui.homework_evaluation')" />

<x-form method="GET" :action="route('homework.evaluate.index')" :submit="__('ui.load')" data-auto-submit>
    <x-form.select name="homework_id" :label="__('ui.homework')" :value="$homework?->id" col="12">
        <option value="">{{ __('kit.choose') }}</option>
        @foreach($homeworks as $hw)
            <option value="{{ $hw->id }}" @selected($homework && $homework->id == $hw->id)>{{ $hw->title }} — {{ optional($hw->schoolClass)->name }}/{{ optional($hw->section)->name }} · {{ optional($hw->subject)->name }}</option>
        @endforeach
    </x-form.select>
</x-form>

@if($homework)
<div class="card">
    <div class="ui-head-actions">
        <x-ui.badge tone="info">{{ $homework->title }}</x-ui.badge>
        <x-ui.badge tone="muted">{{ __('a5.max_marks') }}: {{ $homework->evaluation_marks !== null ? (0 + $homework->evaluation_marks) : '—' }}</x-ui.badge>
    </div>
</div>

@if(empty($roster))
    <div class="card"><x-ui.empty :text="__('ui.no_records')" /></div>
@else
<x-form :action="route('homework.evaluate.store')" :grid="false" :submit="__('ui.save')">
    <input type="hidden" name="homework_id" value="{{ $homework->id }}">
    <div class="ui-table-wrap">
    <table>
        <thead><tr>
            <th class="col-fit col-sl">#</th>
            <th>{{ __('ui.roll') }}</th>
            <th>{{ __('ui.name') }}</th>
            <th>{{ __('a5.complete') }}</th>
            <th>{{ __('ui.marks') }}</th>
            <th>{{ __('a5.comment') }}</th>
        </tr></thead>
        <tbody>
        @foreach($roster as $row)
            @php($sid = $row['student']->id)
            <tr>
                <td class="col-fit col-sl" data-label="#">{{ $loop->iteration }}</td>
                <td>{{ $row['roll_no'] ?? '—' }}</td>
                <td>{{ $row['student']->full_name }}</td>
                <td>
                    <label class="es-check" style="margin:0">
                        <input type="checkbox" name="complete[{{ $sid }}]" value="1" {{ old("complete.$sid", optional($row['eval'])->is_complete) ? 'checked' : '' }}>
                        <span>{{ __('a5.complete') }}</span>
                    </label>
                </td>
                <td>
                    <input type="number" step="0.01" min="0" max="{{ $homework->evaluation_marks ?? 1000 }}" name="marks[{{ $sid }}]"
                           value="{{ old("marks.$sid", optional($row['eval'])->obtained_marks) }}" aria-label="{{ __('ui.marks') }}: {{ $row['student']->full_name }}">
                    @error("marks.$sid")<p class="es-error" role="alert">{{ $message }}</p>@enderror
                </td>
                <td>
                    <input type="text" maxlength="255" name="comment[{{ $sid }}]" value="{{ old("comment.$sid", optional($row['eval'])->comment) }}" aria-label="{{ __('a5.comment') }}: {{ $row['student']->full_name }}">
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
</x-form>
@endif
@else
<div class="card"><x-ui.empty :text="__('a5.pick_homework')" /></div>
@endif
@endsection
