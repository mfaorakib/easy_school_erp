@php($log = $d['log'])

<x-ui.table :paginator="$log" :title="__('p11.docs_issued')" :per-page="false" :empty="__('p11.docs_none')">
    <x-slot:head>
        <th>{{ __('ui.date') }}</th><th>{{ __('p11.doc_kind') }}</th><th>{{ __('p11.doc_template') }}</th>
        <th>{{ __('p11.serial_no') }}</th><th>{{ __('p11.issued_by') }}</th>
    </x-slot:head>
    @foreach($log as $g)
        @php($isCard = $g->document_type === \Modules\Documents\Models\DocumentGenerationLog::TYPE_ID_CARD)
        <x-ui.tr :loop="$loop">
            <td>{{ $g->generated_at?->format('d M Y H:i') }}</td>
            <td><x-ui.badge :tone="$isCard ? 'info' : 'success'" :label="$isCard ? __('p11.id_card') : __('p11.certificate')" /></td>
            <td><div class="ui-cell-title">{{ ($isCard ? ($d['cards'][$g->template_id] ?? null) : ($d['certs'][$g->template_id] ?? null)) ?? '—' }}</div></td>
            <td dir="ltr">{{ $d['serials'][$g->id] ?? '—' }}</td>
            <td>{{ $g->generatedBy?->name ?? '—' }}</td>
        </x-ui.tr>
    @endforeach
</x-ui.table>

@if($d['numbers']->isNotEmpty())
    <x-ui.table :title="__('p11.doc_numbers')" :per-page="false">
        <x-slot:head>
            <th>{{ __('p11.certificate') }}</th><th>{{ __('p11.document_no') }}</th><th>{{ __('ui.date') }}</th>
        </x-slot:head>
        @foreach($d['numbers'] as $n)
            <x-ui.tr :loop="$loop">
                <td><div class="ui-cell-title">{{ $d['numberNames'][$n->certificate_template_id] ?? '—' }}</div></td>
                <td dir="ltr">{{ $n->document_no }}</td>
                <td>{{ $n->issued_at?->format('d M Y') }}</td>
            </x-ui.tr>
        @endforeach
    </x-ui.table>
@endif

<p class="tp-note no-print">
    <a href="{{ route('documents.idCards.index') }}">{{ __('p11.go_id_cards') }}</a> ·
    <a href="{{ route('documents.certificates.index') }}">{{ __('p11.go_certificates') }}</a>
</p>
