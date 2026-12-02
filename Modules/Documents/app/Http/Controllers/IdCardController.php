<?php

namespace Modules\Documents\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\BanglaPdf;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Auth;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\Documents\Models\DocumentGenerationLog;
use Modules\Documents\Models\IdCardTemplate;
use Modules\Documents\Services\DocumentPrintHistory;
use Modules\Documents\Services\DocumentService;
use Modules\Documents\Services\HolderPicker;

class IdCardController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:documents.generate'),
        ];
    }

    public function index(Request $request, DocumentPrintHistory $printHistory, HolderPicker $picker)
    {
        $templateId = $request->integer('template_id') ?: null;
        $template = $templateId ? IdCardTemplate::find($templateId) : null;

        // The holders the clerk can tick: one page at a time, narrowed by the same filters
        // that "everyone matching" uses when the batch is generated.
        $holders = $template
            ? $picker->page($request, DocumentGenerationLog::TYPE_ID_CARD, $template->holder_type, true, $template->id)
            : null;

        // When each listed holder last had a card printed, so the clerk can see
        // who is still waiting instead of keeping it in their head.
        $printedAt = $template
            ? $printHistory->lastPrintedFor(DocumentGenerationLog::TYPE_ID_CARD, $template->holder_type, $holders->pluck('id')->all(), $template->id)
            : collect();

        $history = DocumentGenerationLog::where('document_type', DocumentGenerationLog::TYPE_ID_CARD)
            ->with('generatedBy')
            ->latest('generated_at')
            ->latest('id')
            ->paginate(10, ['*'], 'history_page')
            ->withQueryString();

        return view('documents::id_cards.index', [
            'templates' => IdCardTemplate::active()->orderBy('name')->pluck('name', 'id'),
            'template' => $template,
            'holders' => $holders,
            'printedAt' => $printedAt,
            'history' => $history,
            'classes' => SchoolClass::active()->orderBy('name')->pluck('name', 'id'),
            'sections' => Section::active()->orderBy('name')->pluck('name', 'id'),
            'matching' => $holders?->total() ?? 0,
            'maxAll' => HolderPicker::cap(),
        ]);
    }

    public function generate(Request $request, DocumentService $documents, HolderPicker $picker)
    {
        $request->validate([
            'template_id' => ['required', 'exists:id_card_templates,id'],
            'holder_ids' => ['nullable', 'array', 'required_without:all_matching', 'min:1', 'max:'.HolderPicker::cap()],
            'holder_ids.*' => ['integer'],
            'all_matching' => ['nullable', 'boolean'],
        ]);

        $template = IdCardTemplate::findOrFail($request->template_id);

        $ids = $picker->idsFor($request, DocumentGenerationLog::TYPE_ID_CARD, $template->holder_type, true, $template->id);

        if ($ids === []) {
            return back()->withErrors(['holder_ids' => __('a9.nobody_matches')]);
        }

        $holders = $picker->holders($template->holder_type, $ids);

        $log = DocumentGenerationLog::create([
            'document_type' => DocumentGenerationLog::TYPE_ID_CARD,
            'template_id' => $template->id,
            'holder_type' => $template->holder_type,
            'holder_ids' => $holders->pluck('id')->all(),
            'holder_count' => $holders->count(),
            'generated_by' => Auth::id(),
            'generated_at' => now(),
        ]);

        return $this->render($request, $template, $log, $holders, $documents);
    }

    /** The same screen as a form-less landing: /documents/id-cards/create has no page of its own (M-11). */
    public function create()
    {
        return redirect()->route('documents.idCards.index');
    }

    /** Re-renders a past generation exactly as it looked then — the same template + holder set, pulled from the history log instead of a fresh selection. */
    public function replay(Request $request, DocumentGenerationLog $log, DocumentService $documents, HolderPicker $picker)
    {
        abort_if($log->document_type !== DocumentGenerationLog::TYPE_ID_CARD, 404);

        $template = IdCardTemplate::withTrashed()->findOrFail($log->template_id);

        $holders = $picker->holders($log->holder_type === 'staff' ? 'staff' : 'student', (array) $log->holder_ids);

        return $this->render($request, $template, $log, $holders, $documents);
    }

    /**
     * HTML stays the default: a browser renders the card artwork and Bengali best, and its
     * "Save as PDF" is free. ?format=pdf is for what a browser cannot do -- emailing a batch,
     * or archiving what was issued. The sheet is always an A4 PORTRAIT page whatever the
     * card's own orientation: landscape cards simply sit two to a row instead of three.
     */
    private function render(Request $request, IdCardTemplate $template, DocumentGenerationLog $log, $holders, DocumentService $documents)
    {
        $cards = $holders->map(fn ($h) => $documents->idCardData($template, $h))->all();
        $backCards = $template->back_enabled
            ? $holders->map(fn ($h) => $documents->idCardBackData($template, $h))->all()
            : [];

        $rendered = view('documents::print.id_cards', [
            'template' => $template,
            'cards' => $cards,
            'backCards' => $backCards,
            // The Download PDF button on the print page itself: the generation is already
            // logged, so the PDF is just this log replayed as a file.
            // mPDF cannot take an @page { size } rule (it answers with hundreds of blank pages): the view leaves it out for the PDF.
            'forPdf' => $request->get('format') === 'pdf',
            'pdfUrl' => route('documents.idCards.replay', $log).'?format=pdf',
        ]);

        if ($request->get('format') === 'pdf') {
            return BanglaPdf::stream($rendered->render(), 'id-cards.pdf', 'A4', 'P');
        }

        return $rendered;
    }
}
