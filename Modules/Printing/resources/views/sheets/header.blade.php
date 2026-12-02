{{-- School name + document title (+ a subtitle line). Needs $doc; optional $sub (string). --}}
<div class="hd">
    <div class="school">{{ \App\Support\School::name() }}</div>
    <div class="doc">{{ $doc }}</div>
    @if(!empty($sub))<div class="sub">{{ $sub }}</div>@endif
</div>
