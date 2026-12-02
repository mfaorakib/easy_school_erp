@extends('layouts.admin')
@section('title', __('ui.admission_applications'))

@section('content')
<x-ui.page-head :title="__('ui.admission_applications')" />

<x-ui.table :paginator="$applications" :search="__('a1.search_applications_ph')" trash selectable :bulk="route('admission.admin.applications.bulk')" bulk-can="admission.reject">
    <x-slot:filters>
        <x-form.select name="status" :options="['pending' => __('ui.pending'), 'confirmed' => __('ui.confirmed'), 'rejected' => __('ui.rejected')]" :value="$status" :placeholder="__('ui.status').': '.__('ui.all')" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.reference_no') }}</th>
        <th>{{ __('ui.name') }}</th>
        <th>{{ __('ui.desired_class') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th>{{ __('ui.date') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($applications as $a)
        <x-ui.tr :loop="$loop" :row="$a">
            <td><code>{{ $a->reference_no }}</code></td>
            <td>
                <div class="ui-cell-title">{{ $a->fullName() }}</div>
                <div class="ui-cell-sub">{{ $a->guardian_mobile ?: '—' }}</div>
            </td>
            <td>{{ $a->desiredClass?->name ?? '—' }}</td>
            <td><x-ui.badge :tone="['pending' => 'warning', 'confirmed' => 'success', 'rejected' => 'danger'][$a->status] ?? 'muted'" :label="__('ui.'.$a->status)" /></td>
            <td>{{ $a->created_at->format('d M Y') }}</td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('admission.admin.applications.show', $a)" view-can="admission.view"
                    :edit="$a->status === 'pending' ? route('admission.admin.applications.edit', $a) : null" edit-can="admission.confirm"
                    :delete="route('admission.admin.applications.destroy', $a)" delete-can="admission.reject"
                    :restore="route('admission.admin.applications.restore', $a->id)"
                    :force="route('admission.admin.applications.force', $a->id)"
                    :trashed="$a->trashed()" :name="$a->fullName().' (#'.$a->reference_no.')'" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
