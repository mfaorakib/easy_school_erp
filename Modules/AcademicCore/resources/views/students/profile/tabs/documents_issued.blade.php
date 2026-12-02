@if($d['issued'] !== null)
@php($iss = $d['issued'])
<x-ui.table :paginator="$iss['log']" :title="__('p5.issued_documents')" :per-page="false" :empty="__('p5.no_issued')">
    <x-slot:head>
        <th>{{ __('ui.date') }}</th><th>{{ __('p5.doc_kind') }}</th><th>{{ __('p5.template') }}</th><th>{{ __('p5.issued_by') }}</th>
    </x-slot:head>
    @foreach($iss['log'] as $g)
        @php($isCard = $g->document_type === \Modules\Documents\Models\DocumentGenerationLog::TYPE_ID_CARD)
        <x-ui.tr :loop="$loop">
            <td>{{ $g->generated_at?->format('d M Y H:i') }}</td>
            <td><x-ui.badge :tone="$isCard ? 'info' : 'success'" :label="$isCard ? __('p5.id_card') : __('p5.certificate')" /></td>
            <td><div class="ui-cell-title">{{ ($isCard ? ($iss['cardNames'][$g->template_id] ?? null) : ($iss['certNames'][$g->template_id] ?? null)) ?? '—' }}</div></td>
            <td>{{ $g->generatedBy?->name ?? '—' }}</td>
        </x-ui.tr>
    @endforeach
</x-ui.table>

@if($iss['numbers']->isNotEmpty())
    <x-ui.table :title="__('p5.certificate_numbers')">
        <x-slot:head>
            <th>{{ __('p5.certificate') }}</th><th>{{ __('p5.document_no') }}</th><th>{{ __('ui.date') }}</th>
        </x-slot:head>
        @foreach($iss['numbers'] as $n)
            <x-ui.tr :loop="$loop">
                <td><div class="ui-cell-title">{{ $iss['certNames'][$n->certificate_template_id] ?? '—' }}</div></td>
                <td dir="ltr">{{ $n->document_no }}</td>
                <td>{{ $n->issued_at?->format('d M Y') }}</td>
            </x-ui.tr>
        @endforeach
    </x-ui.table>
@endif
@endif
