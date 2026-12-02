@extends('layouts.admin')
@section('title', __('p7.title_index'))

@section('content')
<x-ui.page-head :title="__('p7.title_index')" :subtitle="$scoped ? __('p7.subtitle_own') : __('p7.subtitle_all')">
    @include('partials.export-menu', ['route' => 'homework.notebook.export', 'params' => array_filter(request()->only(['q', 'teacher_id', 'class_id', 'section_id', 'subject_id', 'kind', 'from', 'to', 'trashed']), fn ($v) => is_string($v) && $v !== '')])
    <a class="btn btn-ghost" href="{{ route('homework.notebook.report') }}"><i class="fa-solid fa-chart-column" aria-hidden="true"></i>{{ __('p7.coverage_report') }}</a>
    <x-ui.btn-add :href="route('homework.notebook.create')" can="homework.create" :label="__('p7.record_check')" />
</x-ui.page-head>

<x-ui.table :paginator="$checks" :search="__('p7.search_ph')" trash selectable
            :bulk="route('homework.notebook.bulk')" bulk-can="homework.delete">
    <x-slot:filters>
        @unless($scoped)
            <x-form.select name="teacher_id" :options="$teachers" :value="request('teacher_id')" :placeholder="__('p7.all_teachers')" />
        @endunless
        <x-form.select name="class_id" :options="$classes" :value="request('class_id')" :placeholder="__('a5.all_classes')" />
        <x-form.select name="section_id" :options="$sections" :value="request('section_id')" :placeholder="__('a5.all_sections')" />
        <x-form.select name="subject_id" :options="$subjects" :value="request('subject_id')" :placeholder="__('a5.all_subjects')" />
        <x-form.select name="kind" :options="$kinds" :value="request('kind')" :placeholder="__('p7.all_kinds')" />
        <x-form.input type="date" name="from" :value="is_string(request('from')) ? request('from') : ''" aria-label="{{ __('ui.from') }}" title="{{ __('ui.from') }}" />
        <x-form.input type="date" name="to" :value="is_string(request('to')) ? request('to') : ''" aria-label="{{ __('ui.to') }}" title="{{ __('ui.to') }}" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.date') }}</th>
        <th>{{ __('ui.teacher') }}</th>
        <th>{{ __('a5.class_section') }}</th>
        <th>{{ __('ui.subject') }}</th>
        <th>{{ __('p7.kind') }}</th>
        <th class="col-num">{{ __('p7.checked') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($checks as $c)
        @php($pct = $c->total_students > 0 ? (int) round($c->checked_count * 100 / $c->total_students) : null)
        <x-ui.tr :loop="$loop" :row="$c">
            <td>
                <div class="ui-cell-title">{{ $c->check_date?->format('d M Y') }}</div>
                @if($c->remarks)<div class="ui-cell-sub">{{ \Illuminate\Support\Str::limit($c->remarks, 50) }}</div>@endif
            </td>
            <td>{{ $c->teacher?->displayName() ?? '—' }}</td>
            <td>{{ $c->schoolClass?->name }}@if($c->section) · {{ $c->section->name }}@endif</td>
            <td>{{ $c->subject?->name }}</td>
            <td><x-ui.badge tone="info">{{ $c->kindLabel() }}</x-ui.badge></td>
            <td class="col-num">
                <div class="ui-cell-title">{{ $c->checked_count }} / {{ $c->total_students }}</div>
                @if($pct !== null)<div class="ui-cell-sub">{{ $pct }}%</div>@endif
            </td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('homework.notebook.show', $c)" view-can="homework.view"
                    :edit="route('homework.notebook.edit', $c)" edit-can="homework.edit"
                    :delete="route('homework.notebook.destroy', $c)" delete-can="homework.delete"
                    :restore="route('homework.notebook.restore', $c->id)"
                    :force="route('homework.notebook.force', $c->id)"
                    :trashed="$c->trashed()" :name="$c->check_date?->format('d M Y').' · '.$c->schoolClass?->name.' '.$c->section?->name.' · '.$c->subject?->name" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
