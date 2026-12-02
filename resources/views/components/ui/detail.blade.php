{{--
    Read-only "View" page body: a grid of label / value tiles.

        <x-ui.detail :items="[
            __('ui.name') => $m->name,
            __('ui.status') => new \Illuminate\Support\HtmlString('<x-ui.badge ...>'),   // or pass a slot per tile, see below
        ]" />

    A value of null/'' renders "—". For richer tiles use the slot:

        <x-ui.detail>
            <div><dt>Status</dt><dd><x-ui.badge :status="$m->status" /></dd></div>
            <div class="is-wide"><dt>Notes</dt><dd>{{ $m->notes }}</dd></div>
        </x-ui.detail>
--}}
@props(['items' => []])
<div class="card">
    <dl class="ui-dl">
        @foreach($items as $label => $value)
            <div><dt>{{ $label }}</dt><dd>{{ filled($value) || $value === 0 || $value === '0' ? $value : '—' }}</dd></div>
        @endforeach
        {{ $slot }}
    </dl>
</div>
