{{--
    Status pill. Pass `status` and the colour is picked from the word:

        <x-ui.badge status="paid" />                 (green)
        <x-ui.badge :status="$row->status" label="Pending approval" />
        <x-ui.badge tone="danger">Overdue</x-ui.badge>

    tone: success | warning | danger | info | muted (overrides the guess).
--}}
@props(['status' => null, 'label' => null, 'tone' => null])
@php
    $key = strtolower(trim((string) $status));
    $tone ??= match (true) {
        in_array($key, ['active','paid','approved','present','published','completed','complete','confirmed','open','enabled','yes','1','true','success','issued','received','passed','pass','verified','collected','delivered','granted']) => 'success',
        in_array($key, ['pending','partial','draft','late','waiting','processing','scheduled','review','in_progress','in progress','half_day','leave','on_leave','submitted','awaiting']) => 'warning',
        in_array($key, ['inactive','rejected','absent','overdue','failed','fail','cancelled','canceled','closed','disabled','no','0','false','expired','withdrawn','revoked','void','voided','declined','blocked','disposed','trashed']) => 'danger',
        in_array($key, ['new','info','upcoming','assigned','sent','generated','transferred']) => 'info',
        default => 'muted',
    };
    $text = $label ?? (trim((string) $slot) !== '' ? $slot : ($status !== null && $status !== '' ? ucwords(str_replace('_', ' ', (string) $status)) : '—'));
@endphp
<span {{ $attributes->class(['ui-badge', 'is-'.$tone]) }}>{{ $text }}</span>
