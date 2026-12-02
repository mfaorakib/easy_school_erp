{{-- Each tile is shown only to someone who may open the page behind it (QA M-13). --}}
@php
    $__tiles = collect([
        ['perm' => 'students', 'key' => 'students', 'icon' => 'fa-graduation-cap', 'bg' => '#eef2ff', 'fg' => '#4f46e5', 'label' => __('ui.total_students')],
        ['perm' => 'staff', 'key' => 'teachers', 'icon' => 'fa-chalkboard-user', 'bg' => '#ecfeff', 'fg' => '#0891b2', 'label' => __('ui.total_teachers')],
        ['perm' => 'staff', 'key' => 'staff', 'icon' => 'fa-briefcase', 'bg' => '#f0fdf4', 'fg' => '#16a34a', 'label' => __('ui.total_staff')],
        ['perm' => 'students', 'key' => 'guardians', 'icon' => 'fa-people-roof', 'bg' => '#fff7ed', 'fg' => '#ea580c', 'label' => __('ui.total_guardians')],
        ['perm' => 'classes', 'key' => 'classes', 'icon' => 'fa-chalkboard', 'bg' => '#fdf2f8', 'fg' => '#db2777', 'label' => __('ui.total_classes')],
    ])->filter(fn ($t) => ! empty($see[$t['perm']]));
@endphp
@if($__tiles->isNotEmpty())
<div class="kpi-row">
    @foreach($__tiles as $t)
    <div class="kpi" data-kpi="{{ $t['key'] }}">
        <div class="ic" style="background:{{ $t['bg'] }};color:{{ $t['fg'] }}"><i class="fa-solid {{ $t['icon'] }}" aria-hidden="true"></i></div>
        <div class="n" data-count="{{ (int) $kpis[$t['key']] }}">{{ number_format($kpis[$t['key']]) }}</div>
        <div class="l">{{ $t['label'] }}</div>
    </div>
    @endforeach
</div>
<script>
(function(){
    var els = document.querySelectorAll('.kpi-row .kpi .n[data-count]');
    if(!els.length) return;
    var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if(reduceMotion) return; // keep the server-rendered final numbers, no animation

    var DURATION = 650;
    els.forEach(function(el){
        var target = parseInt(el.getAttribute('data-count'), 10) || 0;
        if(target <= 0){ return; }
        var startTime = null;
        function frame(ts){
            if(startTime === null) startTime = ts;
            var progress = Math.min(1, (ts - startTime) / DURATION);
            var eased = 1 - Math.pow(1 - progress, 3); // ease-out cubic
            var value = Math.round(eased * target);
            el.textContent = value.toLocaleString('en-US');
            if(progress < 1){
                requestAnimationFrame(frame);
            } else {
                el.textContent = target.toLocaleString('en-US');
            }
        }
        el.textContent = '0';
        requestAnimationFrame(frame);
    });
})();
</script>
@endif
