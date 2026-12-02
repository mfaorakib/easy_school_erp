@extends('layouts.admin')
@section('title', __('ui.licences'))

@section('content')
<x-ui.page-head :title="__('ui.licences')" :subtitle="__('ui.licence_intro')" />

{{--
    Read-only by design. Activation is a vendor act (artisan, on the server),
    so this screen states what is bought and what is running out; it never
    offers a switch. See Modules\Settings\Http\Controllers\LicenceController.
--}}
@if($anyExpiring)
    <div class="alert alert-danger" style="margin-bottom:1rem">
        <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
        {{ __('ui.licence_expiring_warning') }}
    </div>
@endif

<x-ui.table>
    <x-slot:head>
        <th>{{ __('ui.licence_feature') }}</th>
        <th>{{ __('ui.licence_status') }}</th>
        <th>{{ __('ui.licence_valid_until') }}</th>
    </x-slot:head>

    @foreach($rows as $r)
        <x-ui.tr :loop="$loop">
            <td>
                <div class="ui-cell-title">{{ $r['name'] }}</div>
                <div class="ui-cell-sub">{{ $r['blurb'] }}</div>
                @unless($r['active'])
                    <div class="ui-cell-sub">{{ __('ui.licence_not_purchased_hint') }}</div>
                @endunless
            </td>
            <td>
                @if($r['active'])
                    <x-ui.badge tone="success">{{ __('ui.licence_active') }}</x-ui.badge>
                @else
                    <x-ui.badge tone="muted">{{ __('ui.licence_inactive') }}</x-ui.badge>
                @endif
            </td>
            <td>
                @if(! $r['active'])
                    —
                @elseif($r['expires_at'] === null)
                    {{ __('ui.licence_never_expires') }}
                @else
                    {{ $r['expires_at']->format('d M Y') }}
                    @if($r['expiring_soon'])
                        <div class="ui-cell-sub" style="color:var(--warning)">{{ __('ui.licence_expiring_soon', ['days' => max(0, $r['days_left'])]) }}</div>
                    @endif
                @endif
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
@endsection
