@extends('layouts.admin')
@section('title', __('ui.licences'))

@section('content')
<div class="page-head"><h1>{{ __('ui.licences') }}</h1></div>

{{--
    Read-only by design. Activation is a vendor act (artisan, on the server),
    so this screen states what is bought and what is running out; it never
    offers a switch. See Modules\Settings\Http\Controllers\LicenceController.
--}}
<div class="card form-full">
    <p style="color:#64748b;margin-top:0">{{ __('ui.licence_intro') }}</p>

    @if($anyExpiring)
        <div class="alert alert-danger" style="margin-bottom:1rem">
            <i class="fa-solid fa-triangle-exclamation"></i>
            {{ __('ui.licence_expiring_warning') }}
        </div>
    @endif

    <div class="overflow-x-auto">
    <table>
        <thead>
            <tr>
                <th>{{ __('ui.licence_feature') }}</th>
                <th>{{ __('ui.licence_status') }}</th>
                <th>{{ __('ui.licence_valid_until') }}</th>
            </tr>
        </thead>
        <tbody>
        @foreach($rows as $r)
            <tr>
                <td>
                    <strong>{{ $r['name'] }}</strong>
                    <div style="color:#64748b;font-size:.86rem;margin-top:.15rem">{{ $r['blurb'] }}</div>
                    @unless($r['active'])
                        <div style="color:#94a3b8;font-size:.82rem;margin-top:.25rem">{{ __('ui.licence_not_purchased_hint') }}</div>
                    @endunless
                </td>
                <td>
                    @if($r['active'])
                        <span class="badge" style="background:var(--success-soft);color:var(--success);border-color:var(--success-soft)">{{ __('ui.licence_active') }}</span>
                    @else
                        <span class="badge">{{ __('ui.licence_inactive') }}</span>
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
                            <div style="color:#b45309;font-size:.82rem;margin-top:.15rem">
                                {{ __('ui.licence_expiring_soon', ['days' => max(0, $r['days_left'])]) }}
                            </div>
                        @endif
                    @endif
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
</div>
@endsection
