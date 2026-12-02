@extends('builder::public.layout')

@section('body')
<section>
    <div class="wrap narrow" style="text-align:center">
        <div style="font-size:3.4rem;line-height:1;margin-bottom:1rem"><i class="fa-solid fa-circle-check" aria-hidden="true"></i></div>
        <h2>{{ __('a1.pub_applied_title') }}</h2>
        <p>{{ __('a1.pub_applied_text') }}</p>

        <div class="card" style="margin:2rem auto;max-width:420px">
            <div class="eyebrow">{{ __('ui.your_reference') }}</div>
            <div style="font-size:2rem;font-weight:800;letter-spacing:.03em;margin:.6rem 0;color:var(--primary)">{{ $application->reference_no }}</div>
            <p style="color:var(--muted);margin:0">{{ __('a1.pub_applied_save') }}</p>
        </div>

        <div style="display:flex;gap:.8rem;justify-content:center;flex-wrap:wrap;margin-top:1.5rem">
            <a href="{{ route('admission.status') }}" class="btn btn-ghost">{{ __('ui.check_status') }}</a>
            <a href="{{ url('/') }}" class="btn btn-ghost">{{ __('a1.pub_back_home') }}</a>
        </div>
    </div>
</section>
@endsection
