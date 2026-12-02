@extends('layouts.admin')
@section('title', __('ui.testimonials'))

@section('content')
<x-ui.page-head :title="__('ui.testimonials')">
    <a href="{{ url('/') }}" target="_blank" rel="noopener" class="btn btn-ghost"><i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i>{{ __('ui.view_site') }}</a>
    <x-ui.btn-add :href="route('builder.testimonials.create')" can="builder.settings.manage" />
</x-ui.page-head>

<x-ui.table :paginator="$testimonials" search trash selectable
            :bulk="route('builder.testimonials.bulk')" bulk-can="builder.settings.manage">
    <x-slot:filters>
        <x-form.select name="status" :options="['active' => __('ui.active'), 'inactive' => __('ui.inactive')]" :value="request('status')" :placeholder="__('a10.all_statuses')" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.name') }}</th>
        <th>{{ __('ui.rating') }}</th>
        <th>{{ __('a10.quote') }}</th>
        <th>{{ __('ui.status') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($testimonials as $t)
        <x-ui.tr :loop="$loop" :row="$t">
            <td>
                <div class="ui-cell-main">
                    <span class="ui-avatar">
                        @if($t->photo_path)
                            <img src="{{ \Modules\Builder\Services\BuilderService::media($t->photo_path) }}" alt="" loading="lazy">
                        @else
                            {{ \App\Support\School::initial($t->name) }}
                        @endif
                    </span>
                    <div>
                        <div class="ui-cell-title">{{ $t->name }}</div>
                        @if($t->designation || $t->organization)<div class="ui-cell-sub">{{ $t->designation }}{{ $t->designation && $t->organization ? ', ' : '' }}{{ $t->organization }}</div>@endif
                    </div>
                </div>
            </td>
            <td><x-ui.badge tone="warning">{{ str_repeat('★', (int) $t->rating) }}</x-ui.badge></td>
            <td>{{ \Illuminate\Support\Str::limit($t->quote, 70) }}</td>
            <td><x-ui.badge :status="$t->is_active ? 'active' : 'inactive'" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('builder.testimonials.show', $t)"
                    :edit="route('builder.testimonials.edit', $t)"
                    :delete="route('builder.testimonials.destroy', $t)"
                    :restore="route('builder.testimonials.restore', $t->id)"
                    :force="route('builder.testimonials.force', $t->id)"
                    :trashed="$t->trashed()" :name="$t->name" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
