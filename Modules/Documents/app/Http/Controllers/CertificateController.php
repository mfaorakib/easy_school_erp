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
use Modules\Documents\Models\CertificateTemplate;
use Modules\Documents\Models\DocumentGenerationLog;
use Modules\Documents\Services\DocumentPrintHistory;
use Modules\Documents\Services\DocumentSerials;
use Modules\Documents\Services\DocumentService;
use Modules\Documents\Services\HolderPicker;

class CertificateController extends Controller implements HasMiddleware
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
        $template = $templateId ? CertificateTemplate::find($templateId) : null;

        // Staff are not filtered to active-only: an Experience Certificate is
        // typically issued to someone who has just LEFT (is_active false), so
        // they must still be pickable here. A "general" template has no holder.
        $holders = $template && $template->holder_type !== CertificateTemplate::HOLDER_GENERAL
            ? $picker->page($request, DocumentGenerationLog::TYPE_CERTIFICATE, $template->holder_type, false, $template->id)
            : null;

        // Same "who already has one" lookup the ID card screen uses, so the two
        // screens cannot disagree about what counts as already printed.
        $printedAt = $holders
            ? $printHistory->lastPrintedFor(DocumentGenerationLog::TYPE_CERTIFICATE, $template->holder_type, $holders->pluck('id')->all(), $template->id)
            : collect();

        $history = DocumentGenerationLog::where('document_type', DocumentGenerationLog::TYPE_CERTIFICATE)
            ->with('generatedBy')
            ->latest('generated_at')
            ->latest('id')
            ->paginate(10, ['*'], 'history_page')
            ->withQueryString();

        return view('documents::certificates.index', [
            'templates' => CertificateTemplate::active()->orderBy('name')->pluck('name', 'id'),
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

    /**
     * /documents/certificates/create is not a page: certificates are generated on
     * the index screen itself, so a link or a typed URL goes there (QA item M-11).
     */
    public function create()
    {
        return redirect()->route('documents.certificates.index');
    }

    public function generate(Request $request, DocumentService $documents, DocumentSerials $serials, HolderPicker $picker)
    {
        $request->validate([
            'template_id' => ['required', 'exists:certificate_templates,id'],
            'holder_ids' => ['nullable', 'array', 'max:'.HolderPicker::cap()],
            'holder_ids.*' => ['integer'],
            'all_matching' => ['nullable', 'boolean'],
        ]);

        $template = CertificateTemplate::findOrFail($request->template_id);
        $general = $template->holder_type === CertificateTemplate::HOLDER_GENERAL;

        // A general certificate has no recipient. Any other needs at least one - a blank
        // certificate with its fields unresolved is not something to hand out, and it
        // would burn a serial number for nothing.
        $holders = collect();
        if (! $general) {
            $ids = $picker->idsFor($request, DocumentGenerationLog::TYPE_CERTIFICATE, $template->holder_type, false, $template->id);
            $holders = $ids === [] ? collect() : $picker->holders($template->holder_type, $ids);

            if ($holders->isEmpty()) {
                return back()->withErrors(['holder_ids' => __('a9.nobody_matches')]);
            }
        }

        $log = DocumentGenerationLog::create([
            'document_type' => DocumentGenerationLog::TYPE_CERTIFICATE,
            'template_id' => $template->id,
            'holder_type' => $template->holder_type,
            'holder_ids' => $holders->pluck('id')->all(),
            'holder_count' => max(1, $holders->count()),
            'generated_by' => Auth::id(),
            'generated_at' => now(),
        ]);

        return $this->render($request, $template, $log, $this->documents($template, $log, $holders, $documents, $serials));
    }

    /**
     * Re-renders a past generation exactly as it looked then - the same template + holder set
     * (or the general/no-holder body), pulled from the history log instead of a fresh selection,
     * with the SAME serial numbers it was issued with.
     */
    public function replay(Request $request, DocumentGenerationLog $log, DocumentService $documents, DocumentSerials $serials, HolderPicker $picker)
    {
        abort_if($log->document_type !== DocumentGenerationLog::TYPE_CERTIFICATE, 404);

        $template = CertificateTemplate::withTrashed()->findOrFail($log->template_id);

        $holders = $template->holder_type === CertificateTemplate::HOLDER_GENERAL || empty($log->holder_ids)
            ? collect()
            : $picker->holders($log->holder_type === CertificateTemplate::HOLDER_STAFF ? 'staff' : 'student', (array) $log->holder_ids);

        // Everyone the batch named has since been deleted for good: nothing left to print.
        $nobodyLeft = ! empty($log->holder_ids) && $holders->isEmpty();

        return $this->render($request, $template, $log, $nobodyLeft ? [] : $this->documents($template, $log, $holders, $documents, $serials));
    }

    /**
     * One document per holder (or the single general one), each carrying the serial
     * DocumentSerials holds for this generation: minted on the first generate, found
     * again on every replay.
     *
     * @return list<array{name:string,body:string,serial:string}>
     */
    private function documents(CertificateTemplate $template, DocumentGenerationLog $log, $holders, DocumentService $documents, DocumentSerials $serials): array
    {
        if ($holders->isEmpty()) {
            $serial = $serials->forLog($log, [])[DocumentSerials::NO_HOLDER];

            return [['name' => '', 'body' => $documents->resolveCertificate($template, null, $serial), 'serial' => $serial]];
        }

        $issued = $serials->forLog($log, $holders->pluck('id')->all());

        return $holders->map(fn ($h) => [
            'name' => $documents->holderName($h),
            'body' => $documents->resolveCertificate($template, $h, $issued[$h->id]),
            'serial' => $issued[$h->id],
        ])->all();
    }

    /**
     * HTML stays the default (the browser renders the artwork and Bengali
     * best); ?format=pdf gives a file to email or archive. The paper turns
     * with the template -- a landscape certificate rendered onto portrait
     * would crop its own border.
     */
    private function render(Request $request, CertificateTemplate $template, DocumentGenerationLog $log, array $docs)
    {
        $rendered = view('documents::print.certificate', [
            'template' => $template,
            'documents' => $docs,
            // The Download PDF button on the print page itself: the generation is already
            // logged, so the PDF is just this log replayed as a file.
            // mPDF cannot take an @page { size } rule (it answers with hundreds of blank pages): the view leaves it out for the PDF.
            'forPdf' => $request->get('format') === 'pdf',
            'pdfUrl' => route('documents.certificates.replay', $log).'?format=pdf',
        ]);

        if ($request->get('format') === 'pdf') {
            $orientation = ($template->orientation ?? 'landscape') === 'landscape' ? 'L' : 'P';

            return BanglaPdf::stream($rendered->render(), 'certificates.pdf', 'A4', $orientation);
        }

        return $rendered;
    }
}
