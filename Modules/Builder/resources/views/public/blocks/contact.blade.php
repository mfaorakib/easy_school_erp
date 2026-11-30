@php
    // Messages and errors are scoped to this form: the Contact and Newsletter
    // sections can sit on the same page and must not echo each other's results.
    $errs = $errors->getBag('contact');
    $wasContact = old('type') === 'contact';
@endphp
<div class="wrap {{ $sec['width'] }}">
    <div class="contact-grid">
        <div class="contact-info">
            <div class="sec-head" style="text-align:start;margin:0 0 24px">
                @if($block->get('eyebrow'))<span class="eyebrow">{{ $block->get('eyebrow') }}</span>@endif
                <h2>{{ $block->get('heading', 'Get in touch') }}</h2>
                @if($block->get('subheading'))<p>{{ $block->get('subheading') }}</p>@endif
            </div>
            <ul class="contact-list">
                @if($block->get('address'))<li><span>📍</span> {{ $block->get('address') }}</li>@endif
                @if($block->get('phone'))<li><span>📞</span> <a href="tel:{{ preg_replace('/[^0-9+]/', '', $block->get('phone')) }}">{{ $block->get('phone') }}</a></li>@endif
                @if($block->get('email'))<li><span>✉️</span> <a href="mailto:{{ $block->get('email') }}">{{ $block->get('email') }}</a></li>@endif
            </ul>
        </div>
        <div class="contact-form card" id="cms-contact">
            @if(session('cms_sent') && session('cms_sent_type') === 'contact')
                <div class="form-ok" role="status">{{ session('cms_sent') }}</div>
            @endif
            @if($errs->any())
                <div class="form-err" role="alert">
                    <ul>@foreach($errs->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
                </div>
            @endif
            <form method="POST" action="{{ route('builder.contact.submit') }}">
                @csrf
                <input type="hidden" name="type" value="contact">
                <div class="field"><label>Name</label><input name="name" maxlength="255" value="{{ $wasContact ? old('name') : '' }}" required></div>
                <div class="field"><label>Email</label><input type="email" name="email" maxlength="255" value="{{ $wasContact ? old('email') : '' }}" required></div>
                <div class="field"><label>Subject</label><input name="subject" maxlength="255" value="{{ $wasContact ? old('subject') : '' }}"></div>
                <div class="field"><label>Message</label><textarea name="body" rows="4" maxlength="5000" required>{{ $wasContact ? old('body') : '' }}</textarea></div>
                <button class="btn btn-primary" type="submit">Send Message</button>
            </form>
        </div>
    </div>
</div>
