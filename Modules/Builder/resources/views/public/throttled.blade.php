@extends('builder::public.layout', ['title' => 'Please wait a moment'])

@section('body')
    <section class="cms-section pad-lg">
        <div class="wrap narrow" style="text-align:center">
            <h2>Please wait a moment</h2>
            <p>
                Several messages were sent from your connection in a short time, so this one was held back
                to keep the form free of spam. Please try again in about {{ $wait }} {{ $wait === 1 ? 'second' : 'seconds' }}.
            </p>
            <p><a class="btn btn-primary" href="{{ $back }}">← Go back</a></p>
        </div>
    </section>
@endsection
