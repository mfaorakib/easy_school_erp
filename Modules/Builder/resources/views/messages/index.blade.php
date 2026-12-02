@extends('layouts.admin')
@section('title', __('ui.messages_inbox'))

@section('content')
<x-ui.page-head :title="__('ui.messages_inbox')" />

<x-ui.table :paginator="$messages" search trash selectable
            :bulk="route('builder.messages.bulk')" bulk-can="builder.messages.view" :empty="request()->hasAny(['q', 'type']) ? null : __('ui.no_messages')">
    <x-slot:filters>
        <x-form.select name="type" :options="['contact' => __('a10.contact_message'), 'subscribe' => __('a10.subscription')]" :value="request('type')" :placeholder="__('a10.all_types')" />
    </x-slot:filters>
    <x-slot:head>
        <th>{{ __('ui.type') }}</th>
        <th>{{ __('ui.name') }}</th>
        <th>{{ __('ui.email') }}</th>
        <th>{{ __('ui.subject') }}</th>
        <th>{{ __('ui.date') }}</th>
        <th class="col-actions">{{ __('ui.actions') }}</th>
    </x-slot:head>

    @foreach($messages as $m)
        <x-ui.tr :loop="$loop" :row="$m">
            <td><x-ui.badge :tone="$m->type === 'subscribe' ? 'info' : 'success'">{{ $m->type === 'subscribe' ? __('a10.subscription') : __('a10.contact_message') }}</x-ui.badge></td>
            <td>{{ $m->name ?: '—' }}</td>
            <td style="overflow-wrap:anywhere">{{ $m->email }}</td>
            <td>
                <div class="ui-cell-title">{{ $m->subject ?: '—' }}</div>
                @if($m->body)<div class="ui-cell-sub" style="overflow-wrap:anywhere">{{ \Illuminate\Support\Str::limit($m->body, 90) }}</div>@endif
            </td>
            <td>{{ $m->created_at->format('d M Y, H:i') }}</td>
            <td class="ui-actions-cell">
                <x-ui.row-actions
                    :view="route('builder.messages.show', $m)"
                    :delete="route('builder.messages.destroy', $m)"
                    :restore="route('builder.messages.restore', $m->id)"
                    :force="route('builder.messages.force', $m->id)"
                    :trashed="$m->trashed()" :name="$m->subject ?: $m->name ?: $m->email" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
