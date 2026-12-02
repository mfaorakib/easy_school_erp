{{--
    The "who do you want a document for" list shared by the ID card and certificate screens.

    $kind        'idCards' | 'certificates'  (route prefix: documents.<kind>.generate)
    $template    the chosen template or null
    $holders     paginator of Student / Staff models, or null (nothing chosen yet / a "general" template)
    $printedAt   holder id => last DocumentGenerationLog
    $templates   id => name   $classes / $sections   id => name
    $matching    how many holders the filters match in total   $maxAll  cap for "everyone matching"
--}}
<style>
    /* The Print / PDF bar. It is a form of its own (not a .ui-filter) so on a phone it wraps and every button is a full-width 44px target
       instead of running off the right edge of a 390px screen. */
    .gen-bar{display:flex;flex-wrap:wrap;align-items:center;gap:.5rem;min-width:0}
    .gen-bar label{margin:0}
    @media (max-width:720px){
        .ui-toolbar-end:has(.gen-bar){width:100%;flex:1 1 100%}
        .gen-bar{width:100%}
        .gen-bar > *{flex:1 1 100%}
        .gen-bar .btn{justify-content:center;min-height:2.75rem}
    }
</style>
@php
    $generateUrl = route('documents.'.$kind.'.generate');
    $isStaff = $template?->holder_type === 'staff';
    $keep = ['class_id', 'section_id', 'q', 'unprinted_only'];
@endphp

<x-ui.table :paginator="$holders" :search="$template ? __('a9.search_people') : false"
            :empty="$template ? __('ui.no_records') : __('ui.select_holders')">
    <x-slot:filters>
        <x-form.select name="template_id" :options="$templates" :value="request('template_id')" :placeholder="__('a9.pick_template')" />
        @if($template && $template->holder_type === 'student')
            <x-form.select name="class_id" :options="$classes" :value="request('class_id')" :placeholder="__('a9.all_classes')" />
            <x-form.select name="section_id" :options="$sections" :value="request('section_id')" :placeholder="__('a9.all_sections')" />
        @endif
        @if($template)
            <x-form.checkbox name="unprinted_only" :label="__('ui.unprinted_only')" :unchecked="null" :checked="request()->boolean('unprinted_only')" />
        @endif
    </x-slot:filters>

    @if($holders && $holders->isNotEmpty())
        <x-slot:toolbar>
            <form id="gen-form" method="POST" action="{{ $generateUrl }}" target="_blank" class="gen-bar">
                @csrf
                <input type="hidden" name="template_id" value="{{ $template->id }}">
                @foreach($keep as $k)
                    @if(filled(request($k)))<input type="hidden" name="{{ $k }}" value="{{ request($k) }}">@endif
                @endforeach
                @if($matching > $holders->count())
                    <x-form.checkbox name="all_matching" :label="__('a9.all_matching', ['n' => min($matching, $maxAll)])" :unchecked="null" :checked="false" />
                @endif
                <button class="btn btn-sm" type="submit"><i class="fa-solid fa-print" aria-hidden="true"></i>{{ __('ui.generate_print') }}</button>
                {{-- formaction keeps one form: the same selection, rendered as a real PDF file instead of the print-friendly HTML page. --}}
                <button class="btn btn-sm btn-ghost" type="submit" formaction="{{ $generateUrl }}?format=pdf"><i class="fa-solid fa-file-pdf" aria-hidden="true"></i>{{ __('ui.download_pdf') }}</button>
            </form>
        </x-slot:toolbar>
    @endif

    <x-slot:head>
        <th class="col-check"><input type="checkbox" data-check-all aria-label="{{ __('kit.select_all') }}"></th>
        <th>{{ __('ui.name') }}</th>
        <th>{{ $isStaff ? __('a9.staff_id') : __('a9.admission_no') }}</th>
        <th>{{ __('ui.last_printed') }}</th>
    </x-slot:head>

    @if($holders)
        @foreach($holders as $h)
            <x-ui.tr :loop="$loop" :row="$h">
                <td class="col-check" data-label=""><input type="checkbox" name="holder_ids[]" value="{{ $h->id }}" form="gen-form" data-check-row aria-label="{{ __('kit.select_row') }}"></td>
                <td>
                    <div class="ui-cell-main">
                        <span class="ui-avatar">{{ mb_strtoupper(mb_substr($isStaff ? $h->displayName() : (string) $h->full_name, 0, 1)) }}</span>
                        <div><div class="ui-cell-title">{{ $isStaff ? $h->displayName() : $h->full_name }}</div></div>
                    </div>
                </td>
                <td>{{ $isStaff ? $h->staff_no : $h->admission_no }}</td>
                <td>
                    @if($printedAt->has($h->id))
                        {{ $printedAt[$h->id]->generated_at?->format('d M Y') }}
                    @else
                        <x-ui.badge tone="muted" :label="__('ui.never_printed')" />
                    @endif
                </td>
            </x-ui.tr>
        @endforeach
    @endif
</x-ui.table>
