@php
    $errs = $errors->getBag('subscribe');
    $wasSubscribe = old('type') === 'subscribe';
@endphp
<div class="wrap narrow" style="text-align:center" id="cms-newsletter">
    <h2>{{ $block->get('heading', 'Stay in the loop') }}</h2>
    @if($block->get('subtext'))<p style="max-width:520px;margin-inline:auto">{{ $block->get('subtext') }}</p>@endif
    @if(session('cms_sent') && session('cms_sent_type') === 'subscribe')<div class="form-ok" role="status" style="max-width:520px;margin:1rem auto 0">{{ session('cms_sent') }}</div>@endif
    @if($errs->any())<div class="form-err" role="alert" style="max-width:520px;margin:1rem auto 0">{{ $errs->first() }}</div>@endif
    <form method="POST" action="{{ route('builder.contact.submit') }}" class="newsletter-form">
        @csrf
        <input type="hidden" name="type" value="subscribe">
        <input type="email" name="email" maxlength="255" placeholder="you@example.com" value="{{ $wasSubscribe ? old('email') : '' }}" required>
        <button class="btn btn-primary" type="submit">{{ $block->get('button_label', 'Subscribe') }}</button>
    </form>
</div>
